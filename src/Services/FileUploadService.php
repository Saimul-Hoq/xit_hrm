<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ValidationException;
use App\Traits\Loggable;
use finfo;
use GdImage;
use RuntimeException;
use Throwable;

/**
 * Employee photos: validated, decoded, RE-ENCODED with GD into a fresh JPEG with a random name,
 * stored OUTSIDE the web root (storage/uploads/photos). Nothing from the client is reused:
 * not the bytes, not the name, not the Content-Type.
 *
 * The database stores only the file name (e.g. "3f9c…e1.jpg"); PhotoController serves it.
 */
final class FileUploadService
{
    use Loggable;

    private const ALLOWED_TYPES     = ['image/jpeg', 'image/png'];
    private const MAX_INPUT_SIDE    = 6000;        // pixels, checked BEFORE decoding
    private const MAX_INPUT_PIXELS  = 24_000_000;  // decompression-bomb guard
    private const MAX_OUTPUT_SIDE   = 800;         // stored photos are at most 800 px on the long side
    private const JPEG_QUALITY      = 85;
    private const FILENAME_PATTERN  = '/^[a-f0-9]{32}\.jpg$/';

    public function __construct(
        private readonly string $photoDirectory,
        private readonly int $maxBytes,
    ) {
    }

    /** Did the user choose a file at all? */
    public function hasFile(?array $upload): bool
    {
        return $upload !== null && $upload['error'] !== UPLOAD_ERR_NO_FILE;
    }

    /** "2 MB" for messages. */
    public function maxSizeLabel(): string
    {
        $megabytes = rtrim(rtrim(number_format($this->maxBytes / 1_048_576, 1, '.', ''), '0'), '.');

        return $megabytes . ' MB';
    }

    /**
     * Validates and stores a photo. Returns the new file name.
     *
     * @param array{error: int, tmpName: string, size: int}|null $upload From Request::file()
     * @throws ValidationException ['photo' => message] for anything the user can fix
     * @throws RuntimeException    The storage folder is not writable (a server problem → 500)
     */
    public function storePhoto(?array $upload): string
    {
        if (!$this->hasFile($upload)) {
            throw $this->invalid("Choose a photo (JPG or PNG, at most {$this->maxSizeLabel()}).");
        }

        if ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw $this->tooLarge();
        }

        if ($upload['error'] !== UPLOAD_ERR_OK) {
            $this->logWarning('Photo upload failed.', ['php_upload_error' => $upload['error']]);
            throw $this->invalid('The upload failed. Please try again.');
        }

        if (!is_uploaded_file($upload['tmpName'])) {
            throw $this->invalid('The upload failed. Please try again.');
        }

        if ($upload['size'] > $this->maxBytes) {
            throw $this->tooLarge();
        }

        if ($upload['size'] === 0) {
            throw $this->invalid('The chosen file is empty.');
        }

        // The REAL type, from the bytes (not the extension, not the browser's claim).
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmpName']);

        if (!in_array($mime, self::ALLOWED_TYPES, true)) {
            throw $this->invalid('The photo must be a JPG or PNG image.');
        }

        $source = $this->decode($upload['tmpName'], $mime);
        $source = $this->applyExifOrientation($source, $upload['tmpName'], $mime);
        $canvas = $this->resizeOntoWhite($source);

        return $this->writeJpeg($canvas);
    }

    /** Removes a stored photo. Unknown or malformed names are ignored (never a path outside the folder). */
    public function deletePhoto(?string $filename): void
    {
        $path = $this->photoFile($filename);

        if ($path === null) {
            return;
        }

        try {
            unlink($path);
        } catch (Throwable $exception) {
            $this->logWarning('Could not delete a photo.', ['file' => $filename, 'error' => $exception->getMessage()]);
        }
    }

    /**
     * Absolute path of a stored photo, or null when the name is not one of ours or the file is gone.
     * The strict name pattern makes path traversal ("../") impossible.
     */
    public function photoFile(?string $filename): ?string
    {
        if ($filename === null || preg_match(self::FILENAME_PATTERN, $filename) !== 1) {
            return null;
        }

        $path = $this->photoDirectory . '/' . $filename;

        return is_file($path) ? $path : null;
    }

    // ------------------------------------------------------------------ internals

    private function decode(string $path, string $mime): GdImage
    {
        try {
            $size = getimagesize($path);

            if ($size === false) {
                throw $this->invalid('The photo could not be read. Please choose another JPG or PNG.');
            }

            [$width, $height] = $size;

            if (
                $width < 1 || $height < 1
                || $width > self::MAX_INPUT_SIDE || $height > self::MAX_INPUT_SIDE
                || $width * $height > self::MAX_INPUT_PIXELS
            ) {
                throw $this->invalid('The photo is too large in pixels (at most ' . self::MAX_INPUT_SIDE . ' × ' . self::MAX_INPUT_SIDE . ').');
            }

            $image = $mime === 'image/jpeg' ? imagecreatefromjpeg($path) : imagecreatefrompng($path);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (Throwable) {
            // GD warnings (corrupt data) arrive here as ErrorException via our error handler.
            throw $this->invalid('The photo could not be read. Please choose another JPG or PNG.');
        }

        if (!$image instanceof GdImage) {
            throw $this->invalid('The photo could not be read. Please choose another JPG or PNG.');
        }

        return $image;
    }

    /** Phones store "rotate me" in EXIF; re-encoding drops EXIF, so apply the rotation first. */
    private function applyExifOrientation(GdImage $image, string $path, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $image;
        }

        try {
            $exif = exif_read_data($path);
        } catch (Throwable) {
            return $image;
        }

        if (!is_array($exif)) {
            return $image;
        }

        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3       => 180,
            6       => -90,
            8       => 90,
            default => 0,
        };

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    /** Scales down to MAX_OUTPUT_SIDE and flattens any transparency onto white. */
    private function resizeOntoWhite(GdImage $source): GdImage
    {
        $width  = imagesx($source);
        $height = imagesy($source);
        $scale  = min(1.0, self::MAX_OUTPUT_SIDE / max($width, $height));

        $newWidth  = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($newWidth, $newHeight);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $canvas;
    }

    /** Writes to a temporary name first, then renames: a half-written file never has the final name. */
    private function writeJpeg(GdImage $canvas): string
    {
        if (!is_dir($this->photoDirectory) || !is_writable($this->photoDirectory)) {
            throw new RuntimeException("Photo directory is not writable: {$this->photoDirectory}");
        }

        $filename = bin2hex(random_bytes(16)) . '.jpg';
        $target   = $this->photoDirectory . '/' . $filename;
        $partial  = $target . '.part';

        if (!imagejpeg($canvas, $partial, self::JPEG_QUALITY) || !rename($partial, $target)) {
            if (is_file($partial)) {
                unlink($partial);
            }

            throw new RuntimeException('Could not save the photo.');
        }

        return $filename;
    }

    private function tooLarge(): ValidationException
    {
        return $this->invalid("The photo is too large (at most {$this->maxSizeLabel()}).");
    }

    private function invalid(string $message): ValidationException
    {
        return new ValidationException(['photo' => $message]);
    }
}