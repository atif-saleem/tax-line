<?php

declare(strict_types=1);

require_once __DIR__ . '/db_connect.php';

final class UserClass
{
    private PDO $db;
    private string $uploadRoot;
    private int $maxFileSize;
    private array $allowedMimeTypes = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public function __construct(?PDO $db = null, ?string $uploadRoot = null, int $maxFileSize = 10485760)
    {
        $this->db = $db ?? Database::getConnection();
        $this->uploadRoot = rtrim($uploadRoot ?? dirname(__DIR__) . '/uploads', DIRECTORY_SEPARATOR);
        $this->maxFileSize = $maxFileSize;
    }

    public function registerUser(array $input): array
    {
        $missing = $this->missingRequiredFields($input, ['name', 'username', 'password', 'cnic', 'ntn', 'email']);
        if ($missing !== []) {
            return $this->response(false, 'Required fields are missing.', ['missing' => $missing]);
        }

        $email = trim((string) $input['email']);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->response(false, 'Invalid email address.');
        }

        $password = (string) $input['password'];
        if (strlen($password) < 8) {
            return $this->response(false, 'Password must be at least 8 characters.');
        }

        try {
            $now = (string) time();
            $stmt = $this->db->prepare(
                'INSERT INTO users
                (name, username, password, cnic, ntn, mobile, email, address, reference, pin, register_date, last_update)
                VALUES
                (:name, :username, :password, :cnic, :ntn, :mobile, :email, :address, :reference, :pin, :register_date, :last_update)'
            );

            $stmt->execute([
                ':name' => trim((string) $input['name']),
                ':username' => trim((string) $input['username']),
                ':password' => password_hash($password, PASSWORD_BCRYPT),
                ':cnic' => trim((string) $input['cnic']),
                ':ntn' => trim((string) $input['ntn']),
                ':mobile' => $this->nullableString($input['mobile'] ?? null),
                ':email' => $email,
                ':address' => $this->nullableString($input['address'] ?? null),
                ':reference' => $this->nullableString($input['reference'] ?? null),
                ':pin' => $this->nullableString($input['pin'] ?? null),
                ':register_date' => $now,
                ':last_update' => $now,
            ]);

            return $this->response(true, 'User registered successfully.', ['user_id' => (int) $this->db->lastInsertId()]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to register user.');
        }
    }

    public function registerUserWithCompanies(array $input, array $companyIds): array
    {
        $companyIds = array_values(array_unique(array_filter(array_map('intval', $companyIds), static function (int $id): bool {
            return $id > 0;
        })));

        try {
            $this->db->beginTransaction();

            if ($companyIds !== []) {
                $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
                $companyStmt = $this->db->prepare("SELECT id FROM companies WHERE id IN ({$placeholders})");
                $companyStmt->execute($companyIds);
                $validCompanyIds = array_map('intval', $companyStmt->fetchAll(PDO::FETCH_COLUMN));

                if (count($validCompanyIds) !== count($companyIds)) {
                    $this->db->rollBack();
                    return $this->response(false, 'One or more selected companies are invalid.');
                }
            }

            $registration = $this->registerUser($input);
            if (!$registration['success']) {
                $this->db->rollBack();
                return $registration;
            }

            $userId = (int) $registration['data']['user_id'];
            if ($companyIds !== []) {
                $mappingStmt = $this->db->prepare(
                    'INSERT INTO companies_users (user_id, company_id) VALUES (:user_id, :company_id)'
                );

                foreach ($companyIds as $companyId) {
                    $mappingStmt->execute([
                        ':user_id' => $userId,
                        ':company_id' => $companyId,
                    ]);
                }
            }

            $this->db->commit();
            return $this->response(true, 'User created successfully.', ['user_id' => $userId]);
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('User and company registration failed: ' . $exception->getMessage());
            return $this->response(false, 'Unable to create the user.');
        }
    }

    public function updateUserWithCompanies(int $userId, array $input, array $companyIds): array
    {
        $companyIds = array_values(array_unique(array_filter(array_map('intval', $companyIds), static function (int $id): bool {
            return $id > 0;
        })));

        try {
            $this->db->beginTransaction();

            if ($companyIds !== []) {
                $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
                $companyStmt = $this->db->prepare("SELECT id FROM companies WHERE id IN ({$placeholders})");
                $companyStmt->execute($companyIds);

                if (count($companyStmt->fetchAll(PDO::FETCH_COLUMN)) !== count($companyIds)) {
                    $this->db->rollBack();
                    return $this->response(false, 'One or more selected companies are invalid.');
                }
            }

            $update = $this->updateUser($userId, $input);
            if (!$update['success']) {
                $this->db->rollBack();
                return $update;
            }

            $deleteMappings = $this->db->prepare('DELETE FROM companies_users WHERE user_id = :user_id');
            $deleteMappings->execute([':user_id' => $userId]);

            if ($companyIds !== []) {
                $mappingStmt = $this->db->prepare(
                    'INSERT INTO companies_users (user_id, company_id) VALUES (:user_id, :company_id)'
                );

                foreach ($companyIds as $companyId) {
                    $mappingStmt->execute([
                        ':user_id' => $userId,
                        ':company_id' => $companyId,
                    ]);
                }
            }

            $this->db->commit();
            return $this->response(true, 'User updated successfully.', ['user_id' => $userId]);
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('User and company update failed: ' . $exception->getMessage());
            return $this->response(false, 'Unable to update the user.');
        }
    }

    public function verifyLogin(string $username, string $password): array
    {
        try {
            $stmt = $this->db->prepare('SELECT * FROM users WHERE username = :username LIMIT 1');
            $stmt->execute([':username' => trim($username)]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, (string) $user['password'])) {
                return $this->response(false, 'Invalid username or password.');
            }

            unset($user['password']);
            return $this->response(true, 'Login verified successfully.', ['user' => $user]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to verify login.');
        }
    }

    public function getUserById(int $userId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT id, name, username, cnic, ntn, mobile, email, address, reference, pin, register_date, last_update
                 FROM users WHERE id = :id LIMIT 1'
            );
            $stmt->execute([':id' => $userId]);
            $user = $stmt->fetch();

            if (!$user) {
                return $this->response(false, 'User not found.');
            }

            return $this->response(true, 'User fetched successfully.', ['user' => $user]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to fetch user.');
        }
    }

    public function updateUser(int $userId, array $input): array
    {
        $allowedFields = ['name', 'username', 'cnic', 'ntn', 'mobile', 'email', 'address', 'reference', 'pin'];
        $updates = [];
        $params = [':id' => $userId];

        foreach ($allowedFields as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }

            if ($field === 'email') {
                $email = trim((string) $input[$field]);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return $this->response(false, 'Invalid email address.');
                }
                $params[':email'] = $email;
            } else {
                $params[':' . $field] = $this->nullableString($input[$field]);
            }

            $updates[] = $field . ' = :' . $field;
        }

        if (array_key_exists('password', $input)) {
            $password = (string) $input['password'];
            if (strlen($password) < 8) {
                return $this->response(false, 'Password must be at least 8 characters.');
            }
            $updates[] = 'password = :password';
            $params[':password'] = password_hash($password, PASSWORD_BCRYPT);
        }

        if ($updates === []) {
            return $this->response(false, 'No valid update fields supplied.');
        }

        $updates[] = 'last_update = :last_update';
        $params[':last_update'] = (string) time();

        try {
            $stmt = $this->db->prepare('UPDATE users SET ' . implode(', ', $updates) . ' WHERE id = :id');
            $stmt->execute($params);

            if ($stmt->rowCount() === 0 && !$this->recordExists('users', $userId)) {
                return $this->response(false, 'User not found.');
            }

            return $this->response(true, 'User updated successfully.');
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to update user.');
        }
    }

    public function deleteUser(int $userId): array
    {
        try {
            $files = $this->getRawUserFilePaths($userId);
            $stmt = $this->db->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute([':id' => $userId]);

            if ($stmt->rowCount() === 0) {
                return $this->response(false, 'User not found.');
            }

            foreach ($files as $filePath) {
                if (is_file($filePath)) {
                    unlink($filePath);
                }
            }

            return $this->response(true, 'User deleted successfully.');
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to delete user.');
        }
    }

    public function createCompany(array $input): array
    {
        $missing = $this->missingRequiredFields($input, ['company_name', 'ntn']);
        if ($missing !== []) {
            return $this->response(false, 'Required company fields are missing.', ['missing' => $missing]);
        }

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO companies (company_name, ntn, registration_number)
                 VALUES (:company_name, :ntn, :registration_number)'
            );
            $stmt->execute([
                ':company_name' => trim((string) $input['company_name']),
                ':ntn' => trim((string) $input['ntn']),
                ':registration_number' => $this->nullableString($input['registration_number'] ?? null),
            ]);

            return $this->response(true, 'Company created successfully.', ['company_id' => (int) $this->db->lastInsertId()]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to create company.');
        }
    }

    public function assignCompanyToUser(int $userId, int $companyId): array
    {
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO companies_users (user_id, company_id)
                 VALUES (:user_id, :company_id)'
            );
            $stmt->execute([':user_id' => $userId, ':company_id' => $companyId]);

            return $this->response(true, 'Company assigned to user successfully.', ['mapping_id' => (int) $this->db->lastInsertId()]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to assign company to user.');
        }
    }

    public function getUserCompanies(int $userId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT c.id, c.company_name, c.ntn, c.registration_number
                 FROM companies_users cu
                 INNER JOIN companies c ON c.id = cu.company_id
                 WHERE cu.user_id = :user_id
                 ORDER BY c.company_name ASC'
            );
            $stmt->execute([':user_id' => $userId]);

            return $this->response(true, 'Companies fetched successfully.', ['companies' => $stmt->fetchAll()]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to fetch companies.');
        }
    }

    public function createDepartment(int $userId, string $departmentName): array
    {
        $departmentName = trim($departmentName);
        if ($departmentName === '') {
            return $this->response(false, 'Department name is required.');
        }

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO departments (user_id, department_name)
                 VALUES (:user_id, :department_name)'
            );
            $stmt->execute([':user_id' => $userId, ':department_name' => $departmentName]);

            return $this->response(true, 'Department created successfully.', ['department_id' => (int) $this->db->lastInsertId()]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to create department.');
        }
    }

    public function getUserDepartments(int $userId): array
    {
        try {
            $stmt = $this->db->prepare(
                'SELECT id, user_id, department_name
                 FROM departments
                 WHERE user_id = :user_id
                 ORDER BY department_name ASC'
            );
            $stmt->execute([':user_id' => $userId]);

            return $this->response(true, 'Departments fetched successfully.', ['departments' => $stmt->fetchAll()]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to fetch departments.');
        }
    }

    public function uploadUserFiles(int $userId, array $files): array
    {
        if (!$this->recordExists('users', $userId)) {
            return $this->response(false, 'User not found.');
        }

        $normalizedFiles = $this->normalizeFilesArray($files);
        if ($normalizedFiles === []) {
            return $this->response(false, 'No files were supplied.');
        }

        $userDirectory = $this->uploadRoot . DIRECTORY_SEPARATOR . (string) $userId;
        if (!$this->ensureDirectory($userDirectory)) {
            return $this->response(false, 'Upload directory is not writable.');
        }

        $stored = [];
        $failed = [];
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($normalizedFiles as $file) {
            $validation = $this->validateUpload($file, $finfo);
            if (!$validation['success']) {
                $failed[] = ['file_name' => $file['name'] ?? '', 'message' => $validation['message']];
                continue;
            }

            $originalName = basename((string) $file['name']);
            $storedName = $this->buildStoredFileName($originalName);
            $destination = $userDirectory . DIRECTORY_SEPARATOR . $storedName;

            if (!move_uploaded_file((string) $file['tmp_name'], $destination)) {
                $failed[] = ['file_name' => $originalName, 'message' => 'Unable to move uploaded file.'];
                continue;
            }

            try {
                $stmt = $this->db->prepare(
                    'INSERT INTO data (user_id, file_name, file_path, upload_date)
                     VALUES (:user_id, :file_name, :file_path, :upload_date)'
                );
                $stmt->execute([
                    ':user_id' => $userId,
                    ':file_name' => $originalName,
                    ':file_path' => $destination,
                    ':upload_date' => (string) time(),
                ]);

                $stored[] = [
                    'id' => (int) $this->db->lastInsertId(),
                    'file_name' => $originalName,
                    'file_path' => $destination,
                ];
            } catch (PDOException $exception) {
                if (is_file($destination)) {
                    unlink($destination);
                }
                $failed[] = ['file_name' => $originalName, 'message' => 'Database tracking failed.'];
                error_log('Tax Line file tracking failed: ' . $exception->getMessage());
            }
        }

        return $this->response($stored !== [], 'File upload process completed.', ['stored' => $stored, 'failed' => $failed]);
    }

    public function getUserFiles(int $userId, int $limit = 100, int $offset = 0): array
    {
        $limit = max(1, min($limit, 500));
        $offset = max(0, $offset);

        try {
            $stmt = $this->db->prepare(
                'SELECT id, user_id, file_name, file_path, upload_date
                 FROM data
                 WHERE user_id = :user_id
                 ORDER BY upload_date DESC, id DESC
                 LIMIT :limit OFFSET :offset'
            );
            $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();

            return $this->response(true, 'Files fetched successfully.', ['files' => $stmt->fetchAll()]);
        } catch (PDOException $exception) {
            return $this->handleDatabaseException($exception, 'Unable to fetch files.');
        }
    }

    public function deleteUserFile(int $fileId): array
    {
        try {
            $this->db->beginTransaction();
            $select = $this->db->prepare('SELECT file_path FROM data WHERE id = :id LIMIT 1 FOR UPDATE');
            $select->execute([':id' => $fileId]);
            $file = $select->fetch();

            if (!$file) {
                $this->db->rollBack();
                return $this->response(false, 'File record not found.');
            }

            $delete = $this->db->prepare('DELETE FROM data WHERE id = :id');
            $delete->execute([':id' => $fileId]);
            $this->db->commit();

            if (is_file((string) $file['file_path'])) {
                unlink((string) $file['file_path']);
            }

            return $this->response(true, 'File deleted successfully.');
        } catch (PDOException $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return $this->handleDatabaseException($exception, 'Unable to delete file.');
        }
    }

    private function missingRequiredFields(array $input, array $required): array
    {
        $missing = [];
        foreach ($required as $field) {
            if (!array_key_exists($field, $input) || trim((string) $input[$field]) === '') {
                $missing[] = $field;
            }
        }
        return $missing;
    }

    private function nullableString($value): ?string
    {
        if ($value === null) {
            return null;
        }

        $clean = trim((string) $value);
        return $clean === '' ? null : $clean;
    }

    private function response(bool $success, string $message, array $data = []): array
    {
        return ['success' => $success, 'message' => $message, 'data' => $data];
    }

    private function handleDatabaseException(PDOException $exception, string $publicMessage): array
    {
        error_log($publicMessage . ' ' . $exception->getMessage());
        if ($exception->getCode() === '23000') {
            return $this->response(false, 'Duplicate value or invalid relation supplied.');
        }
        return $this->response(false, $publicMessage);
    }

    private function recordExists(string $table, int $id): bool
    {
        $allowedTables = ['users', 'companies', 'departments', 'data'];
        if (!in_array($table, $allowedTables, true)) {
            throw new InvalidArgumentException('Invalid table name.');
        }

        $stmt = $this->db->prepare("SELECT 1 FROM {$table} WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    private function getRawUserFilePaths(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT file_path FROM data WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);
        return array_column($stmt->fetchAll(), 'file_path');
    }

    private function normalizeFilesArray(array $files): array
    {
        if (!isset($files['name'])) {
            return [];
        }

        if (!is_array($files['name'])) {
            return [$files];
        }

        $normalized = [];
        $count = count($files['name']);
        for ($index = 0; $index < $count; $index++) {
            $normalized[] = [
                'name' => $files['name'][$index] ?? '',
                'type' => $files['type'][$index] ?? '',
                'tmp_name' => $files['tmp_name'][$index] ?? '',
                'error' => $files['error'][$index] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'][$index] ?? 0,
            ];
        }
        return $normalized;
    }

    private function validateUpload(array $file, finfo $finfo): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $this->response(false, $this->uploadErrorMessage((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE)));
        }

        if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > $this->maxFileSize) {
            return $this->response(false, 'File size is invalid or exceeds the configured limit.');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return $this->response(false, 'Invalid uploaded file.');
        }

        $mimeType = $finfo->file($tmpName);
        if (!in_array($mimeType, $this->allowedMimeTypes, true)) {
            return $this->response(false, 'File type is not allowed.');
        }

        return $this->response(true, 'File is valid.');
    }

    private function uploadErrorMessage(int $errorCode): string
    {
        switch ($errorCode) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return 'Uploaded file exceeds the allowed size.';
            case UPLOAD_ERR_PARTIAL:
                return 'File was only partially uploaded.';
            case UPLOAD_ERR_NO_FILE:
                return 'No file was uploaded.';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'Missing temporary upload directory.';
            case UPLOAD_ERR_CANT_WRITE:
                return 'Failed to write file to disk.';
            case UPLOAD_ERR_EXTENSION:
                return 'Upload blocked by a PHP extension.';
            default:
                return 'Unknown file upload error.';
        }
    }

    private function ensureDirectory(string $directory): bool
    {
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            return false;
        }
        return is_writable($directory);
    }

    private function buildStoredFileName(string $originalName): string
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $name = bin2hex(random_bytes(16));
        return $extension !== '' ? $name . '.' . $extension : $name;
    }
}
