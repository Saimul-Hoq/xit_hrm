<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Clock;
use App\Core\Database;
use App\Entities\Employee;
use App\Enums\EmployeeStatus;
use App\Filters\EmployeeFilter;
use InvalidArgumentException;

/**
 * All SQL for the `employees` table. Prepared statements only.
 *
 * Read methods return soft-deleted employees too: callers decide (the admin may view deleted
 * employees; login and the landing page must not). The list methods follow the filter's
 * "show deleted" flag. Write methods never touch a deleted employee (WHERE deleted_at IS NULL)
 * and return the number of changed rows, so callers can detect "nothing changed".
 *
 * The password hash is NEVER part of an Employee; it is returned separately where needed.
 * phone_key (the comparable form of the main phone, UNIQUE) is written here and never read
 * into an Employee: it exists only to keep main phone numbers unique. Soft delete clears it,
 * so a deleted employee's number becomes free again.
 */
final class EmployeeRepository
{
    /** Every column EXCEPT password and phone_key. */
    private const COLUMNS = 'id, employee_id, name, designation, xit_email, joining_date, status,
        shift_duration_minutes, phone, second_phone, personal_email, nid, photo_path, address,
        birth_date, profile_completed_at, deleted_at, created_at, updated_at';

    public function __construct(
        private readonly Database $database,
        private readonly Clock $clock,
    ) {
    }

    /**
     * By internal id (employees.id). Includes soft-deleted employees.
     */
    public function findById(int $id): ?Employee
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM employees WHERE id = ?',
            [$id]
        );

        return $row === null ? null : Employee::fromArray($row, $this->clock);
    }

    /**
     * By the human-readable code (employees.employee_id, e.g. "XIT-001"). Includes soft-deleted.
     */
    public function findByEmployeeId(string $employeeId): ?Employee
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM employees WHERE employee_id = ? LIMIT 1',
            [$employeeId]
        );

        return $row === null ? null : Employee::fromArray($row, $this->clock);
    }

    /**
     * For login only: the employee AND their password hash, in one query. Includes soft-deleted
     * (AuthService decides who may log in).
     *
     * @return array{employee: Employee, passwordHash: string}|null
     */
    public function findCredentialsByEmployeeId(string $employeeId): ?array
    {
        $row = $this->database->fetchOne(
            'SELECT ' . self::COLUMNS . ', password FROM employees WHERE employee_id = ? LIMIT 1',
            [$employeeId]
        );

        if ($row === null) {
            return null;
        }

        return [
            'employee'     => Employee::fromArray($row, $this->clock),
            'passwordHash' => (string) $row['password'],
        ];
    }

    /**
     * Only the hash (first-login "different from temporary" check, later the password change).
     */
    public function findPasswordHash(int $id): ?string
    {
        $row = $this->database->fetchOne('SELECT password FROM employees WHERE id = ?', [$id]);

        return $row === null ? null : (string) $row['password'];
    }

    /**
     * Landing page: active, non-deleted employees, optionally filtered by name, sorted by name.
     *
     * @return list<Employee>
     */
    public function findActiveByName(string $search): array
    {
        $sql    = 'SELECT ' . self::COLUMNS . ' FROM employees WHERE status = ? AND deleted_at IS NULL';
        $params = [EmployeeStatus::Active->value];

        if ($search !== '') {
            $sql     .= ' AND name LIKE ?';
            $params[] = '%' . addcslashes($search, '\\%_') . '%';
        }

        $rows = $this->database->fetchAll($sql . ' ORDER BY name, id', $params);

        return array_map(fn (array $row): Employee => Employee::fromArray($row, $this->clock), $rows);
    }

    /**
     * The admin's daily attendance list: everyone who belongs on that day, sorted by name.
     *   - active, not deleted, joined on or before $date   (shown even without a record = absent)
     *   - OR anyone (also inactive/deleted) who HAS a record on $date
     * Optional search on name / employee ID / official email.
     *
     * @param string $date YYYY-MM-DD
     * @return list<Employee>
     */
    public function findForAttendanceDay(string $date, string $search): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM employees e
                 WHERE ((e.status = ? AND e.deleted_at IS NULL AND e.joining_date <= ?)
                        OR EXISTS (SELECT 1 FROM attendance_records a
                                    WHERE a.employee_id = e.id AND a.attendance_date = ?))';
        $params = [EmployeeStatus::Active->value, $date, $date];

        if ($search !== '') {
            $like     = '%' . addcslashes($search, '\\%_') . '%';
            $sql     .= ' AND (e.name LIKE ? OR e.employee_id LIKE ? OR e.xit_email LIKE ?)';
            array_push($params, $like, $like, $like);
        }

        $rows = $this->database->fetchAll($sql . ' ORDER BY e.name, e.id', $params);

        return array_map(fn (array $row): Employee => Employee::fromArray($row, $this->clock), $rows);
    }

    /**
     * How many employees match the filter (for pagination).
     */
    public function countMatching(EmployeeFilter $filter): int
    {
        [$where, $params] = $this->filterConditions($filter);

        $row = $this->database->fetchOne('SELECT COUNT(*) AS total FROM employees e' . $where, $params);

        return (int) ($row['total'] ?? 0);
    }

    /**
     * One page of matching employees, oldest first (creation order).
     *
     * @return list<Employee>
     */
    public function findMatching(EmployeeFilter $filter, int $limit, int $offset): array
    {
        [$where, $params] = $this->filterConditions($filter);

        $rows = $this->database->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM employees e' . $where . ' ORDER BY e.id LIMIT ? OFFSET ?',
            [...$params, $limit, $offset]
        );

        return array_map(fn (array $row): Employee => Employee::fromArray($row, $this->clock), $rows);
    }

    /**
     * The highest number among IDs of the form <prefix><digits> (e.g. "XIT-007" → 7),
     * INCLUDING soft-deleted employees. 0 when there are none.
     *
     * @param string $prefix Upper-case letters followed by "-" (e.g. "XIT-"); safe to use in a REGEXP
     */
    public function highestEmployeeNumber(string $prefix): int
    {
        if (preg_match('/^[A-Z]+-$/', $prefix) !== 1) {
            throw new InvalidArgumentException("Invalid employee ID prefix '{$prefix}'.");
        }

        $row = $this->database->fetchOne(
            'SELECT MAX(CAST(SUBSTRING(employee_id, ?) AS UNSIGNED)) AS highest
               FROM employees
              WHERE employee_id REGEXP ?',
            [strlen($prefix) + 1, '^' . $prefix . '[0-9]+$']
        );

        return (int) ($row['highest'] ?? 0);
    }

    /**
     * Is this official email used by ANY employee (including soft-deleted)? Case-insensitive.
     *
     * @param int|null $exceptId Ignore this employee (when editing them)
     */
    public function existsByXitEmail(string $xitEmail, ?int $exceptId = null): bool
    {
        $sql    = 'SELECT 1 FROM employees WHERE xit_email = ?';
        $params = [$xitEmail];

        if ($exceptId !== null) {
            $sql     .= ' AND id <> ?';
            $params[] = $exceptId;
        }

        return $this->database->fetchOne($sql . ' LIMIT 1', $params) !== null;
    }

    /**
     * Is this main phone (in its comparable form, see ProfileValidator::phoneKey) used by ANOTHER
     * employee? Deleted employees have no phone_key, so their numbers never count.
     */
    public function existsByPhoneKey(string $phoneKey, int $exceptId): bool
    {
        return $this->database->fetchOne(
            'SELECT 1 FROM employees WHERE phone_key = ? AND id <> ? LIMIT 1',
            [$phoneKey, $exceptId]
        ) !== null;
    }

    /**
     * Inserts a new employee (Category A + password hash). Category B stays NULL until first login.
     * Returns the new internal id.
     */
    public function insert(
        string $employeeId,
        string $name,
        string $designation,
        string $xitEmail,
        string $joiningDate,
        EmployeeStatus $status,
        int $shiftDurationMinutes,
        string $passwordHash,
    ): int {
        $now = $this->clock->nowForDb();

        $this->database->execute(
            'INSERT INTO employees
                (employee_id, name, designation, xit_email, joining_date, status,
                 shift_duration_minutes, password, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$employeeId, $name, $designation, $xitEmail, $joiningDate, $status->value,
             $shiftDurationMinutes, $passwordHash, $now, $now]
        );

        return $this->database->lastInsertId();
    }

    /**
     * Updates the Category A fields the admin may edit. Returns 0 if the employee is deleted
     * (or does not exist), 1 otherwise (updated_at always changes).
     */
    public function update(
        int $id,
        string $employeeId,
        string $name,
        string $designation,
        string $xitEmail,
        string $joiningDate,
        int $shiftDurationMinutes,
    ): int {
        return $this->database->execute(
            'UPDATE employees
                SET employee_id = ?, name = ?, designation = ?, xit_email = ?, joining_date = ?,
                    shift_duration_minutes = ?, updated_at = ?
              WHERE id = ? AND deleted_at IS NULL',
            [$employeeId, $name, $designation, $xitEmail, $joiningDate,
             $shiftDurationMinutes, $this->clock->nowForDb(), $id]
        );
    }

    /**
     * First-login completion: new password + Category B fields (+ optional photo) +
     * profile_completed_at, in ONE UPDATE. Works only once (profile_completed_at IS NULL).
     * Returns 1 when saved, 0 otherwise. A main phone already used by someone else fails with
     * a duplicate-key DatabaseException (UNIQUE phone_key).
     */
    public function completeProfile(
        int $id,
        string $passwordHash,
        string $phone,
        string $phoneKey,
        ?string $secondPhone,
        string $personalEmail,
        ?string $nid,
        string $address,
        string $birthDate,
        ?string $photoPath,
    ): int {
        $now = $this->clock->nowForDb();

        return $this->database->execute(
            'UPDATE employees
                SET password = ?, phone = ?, phone_key = ?, second_phone = ?, personal_email = ?, nid = ?,
                    address = ?, birth_date = ?, photo_path = ?, profile_completed_at = ?, updated_at = ?
              WHERE id = ? AND profile_completed_at IS NULL AND deleted_at IS NULL',
            [$passwordHash, $phone, $phoneKey, $secondPhone, $personalEmail, $nid,
             $address, $birthDate, $photoPath, $now, $now, $id]
        );
    }

    /**
     * The employee edits their own Category B fields. Category A columns are not even mentioned,
     * so no request can change them through here. Returns 1 when saved, 0 if deleted.
     * A main phone already used by someone else fails with a duplicate-key DatabaseException.
     */
    public function updateProfile(
        int $id,
        string $phone,
        string $phoneKey,
        ?string $secondPhone,
        string $personalEmail,
        ?string $nid,
        string $address,
        string $birthDate,
        ?string $photoPath,
    ): int {
        return $this->database->execute(
            'UPDATE employees
                SET phone = ?, phone_key = ?, second_phone = ?, personal_email = ?, nid = ?, address = ?,
                    birth_date = ?, photo_path = ?, updated_at = ?
              WHERE id = ? AND deleted_at IS NULL',
            [$phone, $phoneKey, $secondPhone, $personalEmail, $nid, $address,
             $birthDate, $photoPath, $this->clock->nowForDb(), $id]
        );
    }

    /**
     * Sets (or with null: clears) only the photo. Returns 1 when saved, 0 if deleted.
     */
    public function updatePhotoPath(int $id, ?string $photoPath): int
    {
        return $this->database->execute(
            'UPDATE employees SET photo_path = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$photoPath, $this->clock->nowForDb(), $id]
        );
    }

    /**
     * Returns 0 if the employee is deleted (or does not exist), 1 otherwise.
     */
    public function updateStatus(int $id, EmployeeStatus $status): int
    {
        return $this->database->execute(
            'UPDATE employees SET status = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$status->value, $this->clock->nowForDb(), $id]
        );
    }

    /**
     * Stores a new password hash (rehash on login; later: the employee password change).
     */
    public function updatePassword(int $id, string $passwordHash): int
    {
        return $this->database->execute(
            'UPDATE employees SET password = ?, updated_at = ? WHERE id = ? AND deleted_at IS NULL',
            [$passwordHash, $this->clock->nowForDb(), $id]
        );
    }

    /**
     * Soft delete. The WHERE clause repeats the business rule (inactive, not yet deleted),
     * so a status change made a moment earlier by someone else cannot be bypassed.
     * phone_key is cleared: the main phone number becomes free for other employees
     * (the phone itself stays on the row for the record).
     * Returns 1 when deleted, 0 when the rule did not hold at the moment of writing.
     */
    public function softDelete(int $id): int
    {
        $now = $this->clock->nowForDb();

        return $this->database->execute(
            'UPDATE employees SET deleted_at = ?, phone_key = NULL, updated_at = ?
              WHERE id = ? AND status = ? AND deleted_at IS NULL',
            [$now, $now, $id, EmployeeStatus::Inactive->value]
        );
    }

    /**
     * Turns the filter into " WHERE a AND b ..." plus the values for its placeholders.
     * Only fixed SQL pieces are concatenated; every user value is bound.
     *
     * @return array{0: string, 1: list<int|string>}
     */
    private function filterConditions(EmployeeFilter $filter): array
    {
        $conditions = [];
        $params     = [];

        if (!$filter->showDeleted()) {
            $conditions[] = 'e.deleted_at IS NULL';
        }

        if ($filter->status() !== null) {
            $conditions[] = 'e.status = ?';
            $params[]     = $filter->status()->value;
        }

        if ($filter->departmentId() !== null) {
            // EXISTS, not JOIN: an employee in two departments must still be ONE row.
            $conditions[] = 'EXISTS (SELECT 1 FROM employee_departments ed
                                      WHERE ed.employee_id = e.id AND ed.department_id = ?)';
            $params[]     = $filter->departmentId();
        }

        if ($filter->search() !== '') {
            // % and _ are LIKE wildcards: escape them so they are searched for literally.
            $like         = '%' . addcslashes($filter->search(), '\\%_') . '%';
            $conditions[] = '(e.name LIKE ? OR e.employee_id LIKE ? OR e.xit_email LIKE ?)';
            array_push($params, $like, $like, $like);
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        return [$where, $params];
    }
}