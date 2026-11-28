<?php

declare(strict_types=1);

namespace App\Controllers\Employee;

use App\Core\Request;
use App\Services\AuthService;
use App\Services\EmployeeService;
use App\Services\FileUploadService;

/**
 * The ONLY way a photo leaves storage/uploads/photos (which has no URL).
 *
 *   GET /employee/photo               own()       the logged-in employee's own photo (no id: no peeking)
 *   GET /admin/employees/photo?id=7   forAdmin()  any employee's photo, admin only
 *
 * 404 when there is no photo; views show public/assets/img/default-avatar.png instead.
 */
final class PhotoController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly EmployeeService $employees,
        private readonly FileUploadService $uploads,
    ) {
    }

    public function own(Request $request): void
    {
        $this->send($this->auth->requireEmployee()->getPhotoPath());
    }

    public function forAdmin(Request $request): void
    {
        $this->auth->requireAdmin();

        $id       = (string) $request->query('id');
        $employee = preg_match('/^[1-9]\d{0,9}$/', $id) === 1 ? $this->employees->find((int) $id) : null;

        $this->send($employee?->getPhotoPath());
    }

    private function send(?string $filename): void
    {
        $path = $this->uploads->photoFile($filename);

        if ($path === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Not found.';
            return;
        }

        header('Content-Type: image/jpeg'); // every stored photo is a re-encoded JPEG
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline');
        header('Cache-Control: private, no-store');

        readfile($path);
    }
}