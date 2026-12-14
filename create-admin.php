<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app.php';

$email = strtolower(trim((string) getenv('CAMPUS_ADMIN_EMAIL')));
$password = (string) getenv('CAMPUS_ADMIN_PASSWORD');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !str_ends_with($email, '@cvsu.edu.ph')) {
    fwrite(STDERR, "Set CAMPUS_ADMIN_EMAIL to a valid @cvsu.edu.ph address.\n");
    exit(1);
}

$database = campus_db();
$database->beginTransaction();
try {
    $accountQuery = $database->prepare('SELECT id, role FROM users WHERE email = :email FOR UPDATE');
    $accountQuery->execute(['email' => $email]);
    $account = $accountQuery->fetch();
    $existingSuperAdmin = $database->query(
        "SELECT id FROM users WHERE role = 'super_admin' LIMIT 1"
    )->fetchColumn();

    if ($account && $account['role'] === 'super_admin') {
        $database->commit();
        fwrite(STDOUT, "This account is already a Super Admin. No changes were made.\n");
        exit(0);
    }
    if ($existingSuperAdmin !== false) {
        throw new RuntimeException('A Super Admin already exists. Ask that Super Admin to manage administrator accounts.');
    }

    if ($account) {
        if ($account['role'] !== 'admin') {
            throw new RuntimeException('The selected email belongs to a non-admin account. No account was changed.');
        }
        $promote = $database->prepare("UPDATE users SET role = 'super_admin' WHERE id = :id");
        $promote->execute(['id' => $account['id']]);
        $superAdmin = ['id' => (int) $account['id'], 'role' => 'super_admin'];
        campus_record_admin_activity(
            $database,
            $superAdmin,
            'super_admin_bootstrap',
            'Existing School Admin account was promoted to the first Super Admin.',
            (int) $account['id']
        );
        $database->commit();
        fwrite(STDOUT, "Existing School Admin account {$email} promoted to Super Admin. Its password was not changed.\n");
        exit(0);
    }

    if (strlen($password) < 12 || strlen($password) > 72) {
        throw new RuntimeException('Set CAMPUS_ADMIN_PASSWORD to a password between 12 and 72 characters when creating a new account.');
    }
    $statement = $database->prepare(
        'INSERT INTO users (first_name, last_name, program, email, password_hash, role)
         VALUES (:first_name, :last_name, :program, :email, :password_hash, \'super_admin\')'
        . (campus_db_driver() === 'pgsql' ? ' RETURNING id' : '')
    );
    $statement->execute([
        'first_name' => 'School',
        'last_name' => 'Admin',
        'program' => 'Cavite City Campus',
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
    $newAdminId = campus_db_driver() === 'pgsql'
        ? (int) $statement->fetchColumn()
        : (int) $database->lastInsertId();
    campus_record_admin_activity(
        $database,
        ['id' => $newAdminId, 'role' => 'super_admin'],
        'super_admin_bootstrap',
        'Initial Super Admin account was created.',
        $newAdminId
    );
    $database->commit();
} catch (Throwable $error) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    if ($error instanceof PDOException && campus_is_unique_violation($error)) {
        fwrite(STDERR, "The account or Super Admin state changed while bootstrapping. No changes were saved; check existing accounts and try again.\n");
        exit(1);
    }
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "Super Admin bootstrap account created for {$email}.\n");
