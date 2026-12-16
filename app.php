<?php
declare(strict_types=1);

function campus_db_driver(): string
{
    $driver = strtolower(trim((string) (getenv('CAMPUS_FINDS_DB_DRIVER') ?: 'mysql')));
    return in_array($driver, ['pgsql', 'postgres', 'postgresql'], true) ? 'pgsql' : 'mysql';
}

function campus_sql_image_ids_select(): string
{
    $aggregate = campus_db_driver() === 'pgsql'
        ? "STRING_AGG(im.image_id::TEXT, ',' ORDER BY im.image_id)"
        : 'GROUP_CONCAT(im.image_id ORDER BY im.image_id ASC)';

    return "(SELECT {$aggregate} FROM item_images im WHERE im.item_id = i.id) AS image_ids";
}

function campus_is_unique_violation(Throwable $error): bool
{
    return $error instanceof PDOException && in_array((string) $error->getCode(), ['23000', '23505'], true);
}

function campus_sql_recent_request(string $column): string
{
    return campus_db_driver() === 'pgsql'
        ? "{$column} > CURRENT_TIMESTAMP - INTERVAL '60 seconds'"
        : "{$column} > DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)";
}

function campus_sql_expiry_10_minutes(): string
{
    return campus_db_driver() === 'pgsql'
        ? "CURRENT_TIMESTAMP + INTERVAL '10 minutes'"
        : 'DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE)';
}

function campus_db(): PDO
{
    if (campus_db_driver() === 'pgsql') {
        return campus_postgres_db();
    }

    static $database = null;
    if ($database instanceof PDO) {
        return $database;
    }

    $host = getenv('CAMPUS_FINDS_DB_HOST') ?: '127.0.0.1';
    $port = getenv('CAMPUS_FINDS_DB_PORT') ?: '3306';
    $name = getenv('CAMPUS_FINDS_DB_NAME') ?: 'campus_finds';
    $username = getenv('CAMPUS_FINDS_DB_USER') ?: 'root';
    $password = getenv('CAMPUS_FINDS_DB_PASSWORD');
    $password = $password === false ? '' : $password;

    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        throw new RuntimeException('CAMPUS_FINDS_DB_NAME may contain only letters, numbers, and underscores.');
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
    ];
    if (getenv('CAMPUS_FINDS_DB_CREATE') !== '0') {
        $server = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $username, $password, $options);
        $server->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    $database = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", $username, $password, $options);

    $database->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            student_number VARCHAR(100) NULL UNIQUE,
            program VARCHAR(255) NOT NULL DEFAULT '',
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT users_role_check CHECK (role IN ('student', 'staff', 'admin', 'super_admin'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $usersTableDefinition = $database->query('SHOW CREATE TABLE users')->fetch();
    $usersCreateSql = is_array($usersTableDefinition) ? (string) ($usersTableDefinition['Create Table'] ?? '') : '';
    if (str_contains($usersCreateSql, 'users_role_check') && !str_contains($usersCreateSql, "'super_admin'")) {
        $database->exec('ALTER TABLE users DROP CONSTRAINT users_role_check');
        $database->exec("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('student', 'staff', 'admin', 'super_admin'))");
    }
    $database->exec(
        "CREATE TABLE IF NOT EXISTS items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            reporter_id INT UNSIGNED NOT NULL,
            item_type VARCHAR(20) NOT NULL,
            title VARCHAR(255) NOT NULL,
            category VARCHAR(100) NOT NULL,
            brand VARCHAR(100) NULL,
            description TEXT NOT NULL,
            location VARCHAR(255) NOT NULL,
            incident_date DATE NOT NULL,
            tracking_number VARCHAR(30) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            received_by VARCHAR(160) NULL,
            surrendered_by VARCHAR(160) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX items_status_created (status, created_at),
            INDEX items_reporter_created (reporter_id, created_at),
            CONSTRAINT items_reporter_fk FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT items_type_check CHECK (item_type IN ('lost', 'found')),
            CONSTRAINT items_status_check CHECK (status IN ('pending', 'published', 'resolved', 'rejected'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $itemTimeColumn = $database->query("SHOW COLUMNS FROM items LIKE 'incident_time'")->fetch();
    if (!$itemTimeColumn) {
        $database->exec('ALTER TABLE items ADD COLUMN incident_time TIME NULL AFTER incident_date');
    }
    $itemBrandColumn = $database->query("SHOW COLUMNS FROM items LIKE 'brand'")->fetch();
    if (!$itemBrandColumn) {
        $database->exec('ALTER TABLE items ADD COLUMN brand VARCHAR(100) NULL AFTER category');
    }
    foreach (['received_by', 'surrendered_by'] as $custodyColumn) {
        $column = $database->query("SHOW COLUMNS FROM items LIKE '{$custodyColumn}'")->fetch();
        if (!$column) {
            $database->exec("ALTER TABLE items ADD COLUMN {$custodyColumn} VARCHAR(160) NULL");
        }
    }
    $trackingColumn = $database->query("SHOW COLUMNS FROM items LIKE 'tracking_number'")->fetch();
    if (!$trackingColumn) {
        $database->exec('ALTER TABLE items ADD COLUMN tracking_number VARCHAR(30) NULL');
    }
    $database->exec(
        "UPDATE items
         SET tracking_number = CONCAT('CF-', YEAR(created_at), '-', LPAD(id, 6, '0'))
         WHERE tracking_number IS NULL OR tracking_number = ''"
    );
    $trackingIndex = $database->query("SHOW INDEX FROM items WHERE Key_name = 'items_tracking_number_unique'")->fetch();
    if (!$trackingIndex) {
        $database->exec('ALTER TABLE items MODIFY tracking_number VARCHAR(30) NOT NULL');
        $database->exec('ALTER TABLE items ADD UNIQUE INDEX items_tracking_number_unique (tracking_number)');
    }
    $database->exec(
        "CREATE TABLE IF NOT EXISTS item_images (
            image_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id INT UNSIGNED NOT NULL,
            view_angle VARCHAR(10) NULL,
            mime_type VARCHAR(40) NOT NULL,
            image_data LONGBLOB NOT NULL,
            UNIQUE KEY item_images_item_view_angle_unique (item_id, view_angle),
            CONSTRAINT item_images_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
            CONSTRAINT item_images_mime_check CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $itemImageAngleColumn = $database->query("SHOW COLUMNS FROM item_images LIKE 'view_angle'")->fetch();
    if (!$itemImageAngleColumn) {
        $database->exec('ALTER TABLE item_images ADD COLUMN view_angle VARCHAR(10) NULL');
    }
    $itemImageAngleIndex = $database->query(
        "SHOW INDEX FROM item_images WHERE Key_name = 'item_images_item_view_angle_unique'"
    )->fetch();
    if (!$itemImageAngleIndex) {
        $database->exec(
            'ALTER TABLE item_images ADD UNIQUE INDEX item_images_item_view_angle_unique (item_id, view_angle)'
        );
    }
    $itemImageIdColumn = $database->query("SHOW COLUMNS FROM item_images LIKE 'image_id'")->fetch();
    if (!$itemImageIdColumn) {
        $database->exec(
            'ALTER TABLE item_images
             DROP PRIMARY KEY,
             ADD COLUMN image_id INT UNSIGNED NOT NULL AUTO_INCREMENT FIRST,
             ADD PRIMARY KEY (image_id)'
        );
    } else {
        $itemImagePrimaryKeyColumns = $database->query(
            "SHOW INDEX FROM item_images WHERE Key_name = 'PRIMARY'"
        )->fetchAll(PDO::FETCH_ASSOC);
        $itemImagePrimaryKeyColumn = '';
        foreach ($itemImagePrimaryKeyColumns as $primaryKeyColumn) {
            if ((int) ($primaryKeyColumn['Seq_in_index'] ?? 0) === 1) {
                $itemImagePrimaryKeyColumn = (string) ($primaryKeyColumn['Column_name'] ?? '');
                break;
            }
        }
        if ($itemImagePrimaryKeyColumn === 'item_id') {
            $database->exec(
                'ALTER TABLE item_images DROP PRIMARY KEY, ADD PRIMARY KEY (image_id)'
            );
        }
    }
    $database->exec(
        "CREATE TABLE IF NOT EXISTS claims (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id INT UNSIGNED NOT NULL,
            claimant_id INT UNSIGNED NOT NULL,
            details TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY claims_item_claimant (item_id, claimant_id),
            INDEX claims_status_created (status, created_at),
            CONSTRAINT claims_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
            CONSTRAINT claims_claimant_fk FOREIGN KEY (claimant_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT claims_status_check CHECK (status IN ('pending', 'processing', 'approved', 'ready_for_pickup', 'rejected'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->exec(
        "CREATE TABLE IF NOT EXISTS claim_images (
            claim_id INT UNSIGNED NOT NULL PRIMARY KEY,
            mime_type VARCHAR(40) NOT NULL,
            image_data LONGBLOB NOT NULL,
            CONSTRAINT claim_images_claim_fk FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE,
            CONSTRAINT claim_images_mime_check CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp'))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $claimTableDefinition = $database->query('SHOW CREATE TABLE claims')->fetch();
    $claimCreateSql = is_array($claimTableDefinition) ? (string) ($claimTableDefinition['Create Table'] ?? '') : '';
    if (
        str_contains($claimCreateSql, 'claims_status_check')
        && (!str_contains($claimCreateSql, "'processing'") || !str_contains($claimCreateSql, "'ready_for_pickup'"))
    ) {
        $database->exec('ALTER TABLE claims DROP CONSTRAINT claims_status_check');
        $database->exec("ALTER TABLE claims ADD CONSTRAINT claims_status_check CHECK (status IN ('pending', 'processing', 'approved', 'ready_for_pickup', 'rejected'))");
    }
    $database->exec(
        "CREATE TABLE IF NOT EXISTS claim_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            claim_id INT UNSIGNED NOT NULL,
            actor_id INT UNSIGNED NULL,
            status VARCHAR(30) NOT NULL,
            details VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX claim_history_claim_date (claim_id, created_at),
            CONSTRAINT claim_history_claim_fk FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE,
            CONSTRAINT claim_history_actor_fk FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->exec(
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL, 'submitted', 'Ownership claim submitted.', c.created_at
         FROM claims c
         WHERE NOT EXISTS (
             SELECT 1 FROM claim_history h WHERE h.claim_id = c.id AND h.status = 'submitted'
         )"
    );
    $database->exec(
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL, 'unverified', 'Ownership proof is awaiting School Admin verification.', c.created_at
         FROM claims c
         WHERE NOT EXISTS (
             SELECT 1 FROM claim_history h WHERE h.claim_id = c.id AND h.status = 'unverified'
         )"
    );
    $database->exec(
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL, 'waiting', 'Claim is waiting for School Admin review.', c.created_at
         FROM claims c
         WHERE NOT EXISTS (
               SELECT 1 FROM claim_history h WHERE h.claim_id = c.id AND h.status = 'waiting'
           )"
    );
    $database->exec(
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL,
                CASE c.status
                    WHEN 'processing' THEN 'verified'
                    WHEN 'approved' THEN 'approved'
                    WHEN 'ready_for_pickup' THEN 'ready_for_pickup'
                    WHEN 'rejected' THEN 'rejected'
                END,
                CASE c.status
                    WHEN 'processing' THEN 'School Admin verified the ownership proof.'
                    WHEN 'approved' THEN 'Ownership claim approved.'
                    WHEN 'ready_for_pickup' THEN 'Item marked ready for pickup.'
                    WHEN 'rejected' THEN 'Ownership claim rejected.'
                END,
                c.updated_at
         FROM claims c
         WHERE c.status <> 'pending'
           AND NOT EXISTS (
               SELECT 1 FROM claim_history h
               WHERE h.claim_id = c.id
                 AND h.status = CASE c.status
                     WHEN 'processing' THEN 'verified'
                     WHEN 'approved' THEN 'approved'
                     WHEN 'ready_for_pickup' THEN 'ready_for_pickup'
                     WHEN 'rejected' THEN 'rejected'
                 END
           )"
    );
    $database->exec(
        "CREATE TABLE IF NOT EXISTS login_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX login_history_user_date (user_id, logged_at),
            CONSTRAINT login_history_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->exec(
        "CREATE TABLE IF NOT EXISTS admin_activity (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            actor_id INT UNSIGNED NULL,
            actor_role VARCHAR(20) NOT NULL,
            event_type VARCHAR(60) NOT NULL,
            details VARCHAR(500) NOT NULL,
            target_user_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX admin_activity_date (created_at),
            INDEX admin_activity_role_date (actor_role, created_at),
            CONSTRAINT admin_activity_actor_fk FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT admin_activity_target_fk FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->exec(
        "CREATE TABLE IF NOT EXISTS password_reset_codes (
            user_id INT UNSIGNED NOT NULL PRIMARY KEY,
            code_hash VARCHAR(255) NOT NULL,
            expires_at DATETIME NOT NULL,
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            CONSTRAINT password_reset_codes_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->exec(
        "CREATE TABLE IF NOT EXISTS pending_registrations (
            email VARCHAR(254) NOT NULL PRIMARY KEY,
            role VARCHAR(20) NOT NULL DEFAULT 'student',
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            student_number VARCHAR(100) NOT NULL,
            program VARCHAR(255) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            expires_at DATETIME NOT NULL,
            requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            INDEX pending_registrations_expiry (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pendingRegistrationRoleColumn = $database->query("SHOW COLUMNS FROM pending_registrations LIKE 'role'")->fetch();
    if (!$pendingRegistrationRoleColumn) {
        $database->exec("ALTER TABLE pending_registrations ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'student' AFTER email");
    }
    $database->exec(
        "CREATE TABLE IF NOT EXISTS item_history (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            item_id INT UNSIGNED NOT NULL,
            actor_id INT UNSIGNED NULL,
            event_type VARCHAR(30) NOT NULL,
            details VARCHAR(255) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX item_history_item_date (item_id, created_at),
            INDEX item_history_date (created_at),
            CONSTRAINT item_history_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
            CONSTRAINT item_history_actor_fk FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->exec(
        "INSERT INTO item_history (item_id, actor_id, event_type, details, created_at)
         SELECT i.id, i.reporter_id, 'reported', CONCAT('Student reported a ', i.item_type, ' item.'), i.created_at
         FROM items i
         WHERE NOT EXISTS (
             SELECT 1 FROM item_history h WHERE h.item_id = i.id AND h.event_type = 'reported'
         )"
    );
    $database->exec(
        "INSERT INTO item_history (item_id, actor_id, event_type, details, created_at)
         SELECT i.id, NULL, 'status_changed', CONCAT('Current status: ', i.status), i.updated_at
         FROM items i
         WHERE i.status <> 'pending' AND i.updated_at > i.created_at
           AND NOT EXISTS (
               SELECT 1 FROM item_history h WHERE h.item_id = i.id AND h.event_type = 'status_changed'
           )"
    );

    return $database;
}

function campus_postgres_db(): PDO
{
    static $database = null;
    if ($database instanceof PDO) {
        return $database;
    }

    $host = getenv('CAMPUS_FINDS_DB_HOST') ?: '';
    $port = getenv('CAMPUS_FINDS_DB_PORT') ?: '5432';
    $name = getenv('CAMPUS_FINDS_DB_NAME') ?: 'postgres';
    $username = getenv('CAMPUS_FINDS_DB_USER') ?: '';
    $password = getenv('CAMPUS_FINDS_DB_PASSWORD');
    $password = $password === false ? '' : $password;
    $sslMode = getenv('CAMPUS_FINDS_DB_SSLMODE') ?: 'require';

    if ($host === '' || $username === '') {
        throw new RuntimeException('CAMPUS_FINDS_DB_HOST and CAMPUS_FINDS_DB_USER are required for Supabase.');
    }

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
    ];
    $database = new PDO(
        "pgsql:host={$host};port={$port};dbname={$name};sslmode={$sslMode}",
        $username,
        $password,
        $options
    );

    $schemaStatements = [
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            student_number VARCHAR(100) NULL UNIQUE,
            program VARCHAR(255) NOT NULL DEFAULT '',
            email VARCHAR(254) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL CHECK (role IN ('student', 'staff', 'admin', 'super_admin')),
            created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
        )",
        "CREATE TABLE IF NOT EXISTS items (
            id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            reporter_id INTEGER NOT NULL,
            item_type VARCHAR(20) NOT NULL CHECK (item_type IN ('lost', 'found')),
            title VARCHAR(255) NOT NULL,
            category VARCHAR(100) NOT NULL,
            brand VARCHAR(100) NULL,
            description TEXT NOT NULL,
            location VARCHAR(255) NOT NULL,
            incident_date DATE NOT NULL,
            incident_time TIME NULL,
            tracking_number VARCHAR(30) NULL,
            received_by VARCHAR(160) NULL,
            surrendered_by VARCHAR(160) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'published', 'resolved', 'rejected')),
            created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT items_reporter_fk FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS item_images (
            image_id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            item_id INTEGER NOT NULL,
            view_angle VARCHAR(10) NULL,
            mime_type VARCHAR(40) NOT NULL CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp')),
            image_data BYTEA NOT NULL,
            CONSTRAINT item_images_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS claims (
            id INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            item_id INTEGER NOT NULL,
            claimant_id INTEGER NOT NULL,
            details TEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'approved', 'ready_for_pickup', 'rejected')),
            created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT claims_item_claimant_unique UNIQUE (item_id, claimant_id),
            CONSTRAINT claims_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
            CONSTRAINT claims_claimant_fk FOREIGN KEY (claimant_id) REFERENCES users(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS claim_images (
            claim_id INTEGER PRIMARY KEY,
            mime_type VARCHAR(40) NOT NULL CHECK (mime_type IN ('image/jpeg', 'image/png', 'image/webp')),
            image_data BYTEA NOT NULL,
            CONSTRAINT claim_images_claim_fk FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS claim_history (
            id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            claim_id INTEGER NOT NULL,
            actor_id INTEGER NULL,
            status VARCHAR(30) NOT NULL,
            details VARCHAR(255) NOT NULL,
            created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT claim_history_claim_fk FOREIGN KEY (claim_id) REFERENCES claims(id) ON DELETE CASCADE,
            CONSTRAINT claim_history_actor_fk FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
        )",
        "CREATE TABLE IF NOT EXISTS login_history (
            id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            user_id INTEGER NOT NULL,
            logged_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT login_history_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS admin_activity (
            id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            actor_id INTEGER NULL,
            actor_role VARCHAR(20) NOT NULL,
            event_type VARCHAR(60) NOT NULL,
            details VARCHAR(500) NOT NULL,
            target_user_id INTEGER NULL,
            created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT admin_activity_actor_fk FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT admin_activity_target_fk FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL
        )",
        "CREATE TABLE IF NOT EXISTS password_reset_codes (
            user_id INTEGER PRIMARY KEY,
            code_hash VARCHAR(255) NOT NULL,
            expires_at TIMESTAMPTZ NOT NULL,
            requested_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts >= 0),
            CONSTRAINT password_reset_codes_user_fk FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )",
        "CREATE TABLE IF NOT EXISTS pending_registrations (
            email VARCHAR(254) PRIMARY KEY,
            role VARCHAR(20) NOT NULL DEFAULT 'student' CHECK (role IN ('student', 'staff')),
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            student_number VARCHAR(100) NOT NULL,
            program VARCHAR(255) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            expires_at TIMESTAMPTZ NOT NULL,
            requested_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            attempts SMALLINT NOT NULL DEFAULT 0 CHECK (attempts >= 0)
        )",
        "CREATE TABLE IF NOT EXISTS item_history (
            id BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
            item_id INTEGER NOT NULL,
            actor_id INTEGER NULL,
            event_type VARCHAR(30) NOT NULL,
            details VARCHAR(255) NOT NULL,
            created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT item_history_item_fk FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE,
            CONSTRAINT item_history_actor_fk FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
        )",
        'CREATE INDEX IF NOT EXISTS items_status_created ON items (status, created_at)',
        'CREATE INDEX IF NOT EXISTS items_reporter_created ON items (reporter_id, created_at)',
        'CREATE INDEX IF NOT EXISTS admin_activity_date ON admin_activity (created_at)',
        'CREATE INDEX IF NOT EXISTS admin_activity_role_date ON admin_activity (actor_role, created_at)',
        'CREATE INDEX IF NOT EXISTS claims_status_created ON claims (status, created_at)',
        'CREATE INDEX IF NOT EXISTS claim_history_claim_date ON claim_history (claim_id, created_at)',
        'CREATE INDEX IF NOT EXISTS item_history_item_date ON item_history (item_id, created_at)',
        'CREATE INDEX IF NOT EXISTS item_history_date ON item_history (created_at)',
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL, 'submitted', 'Ownership claim submitted.', c.created_at
         FROM claims c
         WHERE NOT EXISTS (
             SELECT 1 FROM claim_history h WHERE h.claim_id = c.id AND h.status = 'submitted'
         )",
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL, 'unverified', 'Ownership proof is awaiting School Admin verification.', c.created_at
         FROM claims c
         WHERE NOT EXISTS (
             SELECT 1 FROM claim_history h WHERE h.claim_id = c.id AND h.status = 'unverified'
         )",
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL, 'waiting', 'Claim is waiting for School Admin review.', c.created_at
         FROM claims c
         WHERE NOT EXISTS (
             SELECT 1 FROM claim_history h WHERE h.claim_id = c.id AND h.status = 'waiting'
         )",
        "INSERT INTO claim_history (claim_id, actor_id, status, details, created_at)
         SELECT c.id, NULL,
                CASE c.status
                    WHEN 'processing' THEN 'verified'
                    WHEN 'approved' THEN 'approved'
                    WHEN 'ready_for_pickup' THEN 'ready_for_pickup'
                    WHEN 'rejected' THEN 'rejected'
                END,
                CASE c.status
                    WHEN 'processing' THEN 'School Admin verified the ownership proof.'
                    WHEN 'approved' THEN 'Ownership claim approved.'
                    WHEN 'ready_for_pickup' THEN 'Item marked ready for pickup.'
                    WHEN 'rejected' THEN 'Ownership claim rejected.'
                END,
                c.updated_at
         FROM claims c
         WHERE c.status <> 'pending'
           AND NOT EXISTS (
               SELECT 1 FROM claim_history h
               WHERE h.claim_id = c.id
                 AND h.status = CASE c.status
                     WHEN 'processing' THEN 'verified'
                     WHEN 'approved' THEN 'approved'
                     WHEN 'ready_for_pickup' THEN 'ready_for_pickup'
                     WHEN 'rejected' THEN 'rejected'
                 END
           )",
        "INSERT INTO item_history (item_id, actor_id, event_type, details, created_at)
         SELECT i.id, i.reporter_id, 'reported', concat('Student reported a ', i.item_type, ' item.'), i.created_at
         FROM items i
         WHERE NOT EXISTS (
             SELECT 1 FROM item_history h WHERE h.item_id = i.id AND h.event_type = 'reported'
         )",
        "INSERT INTO item_history (item_id, actor_id, event_type, details, created_at)
         SELECT i.id, NULL, 'status_changed', concat('Current status: ', i.status), i.updated_at
         FROM items i
         WHERE i.status <> 'pending' AND i.updated_at > i.created_at
           AND NOT EXISTS (
               SELECT 1 FROM item_history h WHERE h.item_id = i.id AND h.event_type = 'status_changed'
           )",
    ];

    foreach ($schemaStatements as $schemaStatement) {
        $database->exec($schemaStatement);
    }
    $database->exec(
        'ALTER TABLE item_images
         ADD COLUMN IF NOT EXISTS image_id BIGINT GENERATED BY DEFAULT AS IDENTITY'
    );
    $database->exec('ALTER TABLE item_images ADD COLUMN IF NOT EXISTS view_angle VARCHAR(10) NULL');
    $database->exec('UPDATE item_images SET image_id = DEFAULT WHERE image_id IS NULL');
    $database->exec('ALTER TABLE item_images ALTER COLUMN image_id SET NOT NULL');
    $database->exec(
        'CREATE UNIQUE INDEX IF NOT EXISTS item_images_item_view_angle_unique
         ON item_images (item_id, view_angle)'
    );
    $itemImagePrimaryKey = $database->query(
        "SELECT conname, pg_get_constraintdef(oid) AS definition
         FROM pg_constraint
         WHERE conrelid = 'item_images'::regclass AND contype = 'p'"
    )->fetch(PDO::FETCH_ASSOC);
    if (
        is_array($itemImagePrimaryKey)
        && str_contains((string) $itemImagePrimaryKey['definition'], '(item_id)')
    ) {
        $constraintName = str_replace('"', '""', (string) $itemImagePrimaryKey['conname']);
        $database->exec('ALTER TABLE item_images DROP CONSTRAINT "' . $constraintName . '"');
        $database->exec('ALTER TABLE item_images ADD PRIMARY KEY (image_id)');
    }
    $database->exec('ALTER TABLE items ADD COLUMN IF NOT EXISTS received_by VARCHAR(160) NULL');
    $database->exec('ALTER TABLE items ADD COLUMN IF NOT EXISTS surrendered_by VARCHAR(160) NULL');
    $database->exec('ALTER TABLE items ADD COLUMN IF NOT EXISTS tracking_number VARCHAR(30)');
    $database->exec(
        "UPDATE items
         SET tracking_number = 'CF-' || TO_CHAR(created_at, 'YYYY') || '-' || LPAD(id::TEXT, 6, '0')
         WHERE tracking_number IS NULL OR tracking_number = ''"
    );
    $trackingNotNull = $database->query(
        "SELECT is_nullable FROM information_schema.columns
         WHERE table_name = 'items' AND column_name = 'tracking_number'"
    )->fetchColumn();
    if ($trackingNotNull === 'YES') {
        $database->exec('ALTER TABLE items ALTER COLUMN tracking_number SET NOT NULL');
        $database->exec('ALTER TABLE items ADD CONSTRAINT items_tracking_number_unique UNIQUE (tracking_number)');
    }
    $database->exec("ALTER TABLE pending_registrations ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'student'");
    $database->exec('ALTER TABLE items ADD COLUMN IF NOT EXISTS brand VARCHAR(100) NULL');


    $userRoleConstraint = $database->query(
        "SELECT pg_get_constraintdef(oid)
         FROM pg_constraint
         WHERE conrelid = 'users'::regclass AND conname = 'users_role_check'"
    )->fetchColumn();
    if (is_string($userRoleConstraint) && !str_contains($userRoleConstraint, "'super_admin'")) {
        $database->exec('ALTER TABLE users DROP CONSTRAINT users_role_check');
        $database->exec("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('student', 'staff', 'admin', 'super_admin'))");
    }

    return $database;
}

function campus_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') {
        return;
    }

    $sessionPath = __DIR__ . DIRECTORY_SEPARATOR . '.runtime-sessions';
    if (!is_dir($sessionPath)) {
        mkdir($sessionPath, 0700, true);
    }
    session_save_path($sessionPath);

    session_name('campus_finds_session');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);
    session_start();
}

function campus_public_user(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'firstName' => $user['first_name'],
        'lastName' => $user['last_name'],
        'studentNumber' => $user['student_number'],
        'program' => $user['program'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
}

function campus_current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $statement = campus_db()->prepare(
        'SELECT id, first_name, last_name, student_number, program, email, role
         FROM users WHERE id = :id'
    );
    $statement->execute(['id' => $_SESSION['user_id']]);
    $user = $statement->fetch();
    return $user ?: null;
}

function campus_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function campus_record_claim_history(PDO $database, int $claimId, ?int $actorId, string $status, string $details): void
{
    $statement = $database->prepare(
        'INSERT INTO claim_history (claim_id, actor_id, status, details)
         VALUES (:claim_id, :actor_id, :status, :details)'
    );
    $statement->execute([
        'claim_id' => $claimId,
        'actor_id' => $actorId,
        'status' => $status,
        'details' => $details,
    ]);
}

function campus_input_text(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
}

/**
 * Return common English and Filipino words that add little meaning to an item match.
 */
function campus_ml_stop_words(): array
{
    static $stopWords = null;
    if ($stopWords === null) {
        $stopWords = array_fill_keys([
            'a', 'an', 'and', 'ang', 'at', 'by', 'for', 'from', 'in', 'is', 'it', 'item',
            'ko', 'mga', 'na', 'ng', 'of', 'on', 'or', 'para', 'sa', 'the', 'this', 'to',
            'with', 'yung', 'ito', 'isang', 'may', 'po', 'ako', 'si', 'that',
        ], true);
    }
    return $stopWords;
}

/**
 * Convert an item field into small, privacy-safe text tokens for local matching.
 */
function campus_ml_tokens(string $text): array
{
    $lowerText = function_exists('mb_strtolower')
        ? mb_strtolower($text, 'UTF-8')
        : strtolower($text);
    $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $lowerText);
    if (!is_string($normalized)) {
        return [];
    }

    $rawTokens = preg_split('/\s+/u', trim($normalized), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stopWords = campus_ml_stop_words();
    $tokens = [];
    foreach ($rawTokens as $token) {
        $length = function_exists('mb_strlen') ? mb_strlen($token, 'UTF-8') : strlen($token);
        if ($length < 2 || isset($stopWords[$token])) {
            continue;
        }
        $tokens[] = $token;
    }
    return $tokens;
}

/**
 * Build a weighted bag-of-words document. Titles and categories are more useful
 * for matching than long descriptions, so they receive a higher term frequency.
 */
function campus_ml_item_term_counts(array $item): array
{
    $weightedFields = [
        ['title', 4],
        ['category', 3],
        ['description', 2],
        ['location', 2],
    ];
    $counts = [];
    foreach ($weightedFields as [$field, $weight]) {
        foreach (campus_ml_tokens((string) ($item[$field] ?? '')) as $token) {
            $counts[$token] = ($counts[$token] ?? 0) + $weight;
        }
    }
    return $counts;
}

function campus_ml_field_token_set(array $item, string $field): array
{
    return array_fill_keys(campus_ml_tokens((string) ($item[$field] ?? '')), true);
}

function campus_ml_token_overlap(array $left, array $right): float
{
    if ($left === [] || $right === []) {
        return 0.0;
    }
    $shared = count(array_intersect_key($left, $right));
    return $shared / max(1, min(count($left), count($right)));
}

function campus_ml_cosine_similarity(array $leftCounts, array $rightCounts, array $idf): float
{
    if ($leftCounts === [] || $rightCounts === []) {
        return 0.0;
    }

    $dot = 0.0;
    $leftMagnitude = 0.0;
    $rightMagnitude = 0.0;
    $terms = array_unique(array_merge(array_keys($leftCounts), array_keys($rightCounts)));
    foreach ($terms as $term) {
        $termIdf = (float) ($idf[$term] ?? 1.0);
        $leftWeight = (isset($leftCounts[$term]) ? 1.0 + log((float) $leftCounts[$term]) : 0.0) * $termIdf;
        $rightWeight = (isset($rightCounts[$term]) ? 1.0 + log((float) $rightCounts[$term]) : 0.0) * $termIdf;
        $dot += $leftWeight * $rightWeight;
        $leftMagnitude += $leftWeight ** 2;
        $rightMagnitude += $rightWeight ** 2;
    }

    if ($leftMagnitude <= 0.0 || $rightMagnitude <= 0.0) {
        return 0.0;
    }
    return $dot / (sqrt($leftMagnitude) * sqrt($rightMagnitude));
}

function campus_ml_days_apart(string $leftDate, string $rightDate): ?int
{
    try {
        $left = new DateTimeImmutable($leftDate);
        $right = new DateTimeImmutable($rightDate);
    } catch (Throwable) {
        return null;
    }
    return (int) $left->diff($right)->days;
}

function campus_ml_pair_score(array $lost, array $found, array $vectors, array $idf): array
{
    $lostId = (int) $lost['id'];
    $foundId = (int) $found['id'];
    $titleOverlap = campus_ml_token_overlap(
        campus_ml_field_token_set($lost, 'title'),
        campus_ml_field_token_set($found, 'title')
    );
    $descriptionOverlap = campus_ml_token_overlap(
        campus_ml_field_token_set($lost, 'description'),
        campus_ml_field_token_set($found, 'description')
    );
    $locationOverlap = campus_ml_token_overlap(
        campus_ml_field_token_set($lost, 'location'),
        campus_ml_field_token_set($found, 'location')
    );
    $sameCategory = strcasecmp((string) $lost['category'], (string) $found['category']) === 0;
    $daysApart = campus_ml_days_apart((string) $lost['incident_date'], (string) $found['incident_date']);
    $cosine = campus_ml_cosine_similarity($vectors[$lostId] ?? [], $vectors[$foundId] ?? [], $idf);
    $brandMatch = campus_rf_brand_match($lost, $found);

    $score = $cosine * 45;
    $score += min(25, $titleOverlap * 25);
    $score += min(12, $descriptionOverlap * 12);
    $score += min(13, $locationOverlap * 13);
    $score += $sameCategory ? 14 : 0;
    if ($daysApart !== null) {
        $score += $daysApart <= 2 ? 10 : ($daysApart <= 7 ? 7 : ($daysApart <= 30 ? 3 : 0));
    }
    if ($brandMatch === 0.0) {
        $score = campus_rf_apply_brand_mismatch_cap((int) round($score), $brandMatch);
    }

    $reasons = [];
    if ($sameCategory) {
        $reasons[] = 'same category';
    }
    if ($titleOverlap >= 0.2) {
        $reasons[] = 'similar item words';
    }
    if ($descriptionOverlap >= 0.2) {
        $reasons[] = 'similar description';
    }
    if ($locationOverlap >= 0.2) {
        $reasons[] = 'same or nearby location words';
    }
    if ($daysApart !== null && $daysApart <= 7) {
        $reasons[] = 'reported within ' . $daysApart . ' day' . ($daysApart === 1 ? '' : 's');
    }
    if ($brandMatch === 0.0) {
        $reasons[] = 'different brands (match score reduced)';
    }
    if ($reasons === []) {
        $reasons[] = 'similar overall wording';
    }

    $roundedScore = (int) min(100, max(0, round($score)));
    return [
        'score' => $roundedScore,
        'confidence' => $roundedScore >= 75 ? 'high' : ($roundedScore >= 50 ? 'medium' : 'low'),
        'reasons' => $reasons,
        'lost' => [
            'id' => $lostId,
            'title' => (string) $lost['title'],
            'category' => (string) $lost['category'],
            'brand' => (string) ($lost['brand'] ?? ''),
            'location' => (string) $lost['location'],
            'incident_date' => (string) $lost['incident_date'],
        ],
        'found' => [
            'id' => $foundId,
            'title' => (string) $found['title'],
            'category' => (string) $found['category'],
            'brand' => (string) ($found['brand'] ?? ''),
            'location' => (string) $found['location'],
            'incident_date' => (string) $found['incident_date'],
        ],
    ];
}

/**
 * Rank lost/found pairs with local Random Forest and MobileNet models,
 * falling back to TF-IDF text matching when local inference is unavailable.
 */

function campus_ml_image_embeddings(array $items): array
{
    $itemIds = array_values(array_unique(array_filter(
        array_map(static fn (array $item): int => (int) ($item['id'] ?? 0), $items),
        static fn (int $id): bool => $id > 0
    )));

    if ($itemIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($itemIds), '?'));
    $statement = campus_db()->prepare(
        "SELECT item_id, image_data FROM item_images
         WHERE item_id IN ($placeholders)"
    );
    $statement->execute($itemIds);

    $temporaryFiles = [];
    $manifestPath = null;

    try {
        $imagePaths = [];

        while ($image = $statement->fetch(PDO::FETCH_ASSOC)) {
            $itemId = (int) $image['item_id'];
            $temporaryPath = tempnam(sys_get_temp_dir(), 'campus_ml_');

            if ($temporaryPath === false) {
                throw new RuntimeException('Could not create a temporary image file.');
            }

            $temporaryFiles[] = $temporaryPath;

            if (file_put_contents($temporaryPath, $image['image_data']) === false) {
                throw new RuntimeException('Could not save a temporary image file.');
            }

            $imagePaths[(string) $itemId][] = $temporaryPath;
        }

        if ($imagePaths === []) {
            return [];
        }

        $manifestPath = tempnam(sys_get_temp_dir(), 'campus_ml_manifest_');

        if ($manifestPath === false) {
            throw new RuntimeException('Could not create the AI image manifest.');
        }

        file_put_contents(
            $manifestPath,
            json_encode($imagePaths, JSON_THROW_ON_ERROR)
        );

        $pythonPath = __DIR__ . DIRECTORY_SEPARATOR . '.venv'
            . DIRECTORY_SEPARATOR . 'Scripts'
            . DIRECTORY_SEPARATOR . 'python.exe';

        $scriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'ai'
            . DIRECTORY_SEPARATOR . 'image_matcher.py';

        $process = proc_open(
            [$pythonPath, $scriptPath, '--manifest', $manifestPath],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the Python AI process.');
        }

        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        $result = json_decode($output, true);

        if ($exitCode !== 0 || !is_array($result) || isset($result['error'])) {
            throw new RuntimeException(
                'AI image processing failed: ' .
                ($result['error'] ?? $errorOutput ?? 'Unknown error.')
            );
        }

        $embeddings = [];

        foreach ($result['embeddings'] ?? [] as $itemId => $embedding) {
            $embeddings[(int) $itemId] = $embedding;
        }

        return $embeddings;
    } finally {
        foreach ($temporaryFiles as $temporaryFile) {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }

        if ($manifestPath !== null && is_file($manifestPath)) {
            unlink($manifestPath);
        }
    }
}

function campus_ml_suggest_item_category(array $imageData): array
{
    $database = campus_db();
    $allowedCategories = [
        'Electronics',
        'ID / Cards',
        'Books & School Supplies',
        'Personal Items',
        'Clothing & Accessories',
        'Keys',
        'Other',
    ];
    $referenceItems = $database->query(
        "SELECT i.id, i.category
         FROM items i
         WHERE i.status = 'published'
           AND EXISTS (SELECT 1 FROM item_images im WHERE im.item_id = i.id)
         ORDER BY i.created_at DESC, i.id DESC
         LIMIT 60"
    )->fetchAll(PDO::FETCH_ASSOC);

    $temporaryFiles = [];
    $manifestPath = null;

    try {
        $queryImagePaths = [];
        foreach ($imageData as $queryImage) {
            $queryImagePath = tempnam(sys_get_temp_dir(), 'campus_category_query_');
            if ($queryImagePath === false) {
                throw new RuntimeException('Could not create a temporary image file.');
            }
            $temporaryFiles[] = $queryImagePath;

            if (file_put_contents($queryImagePath, $queryImage) === false) {
                throw new RuntimeException('Could not save a selected image.');
            }

            $queryImagePaths[] = $queryImagePath;
        }

        $imageStatement = $database->prepare(
            'SELECT image_data FROM item_images WHERE item_id = :item_id ORDER BY image_id'
        );
        $references = [];

        foreach ($referenceItems as $item) {
            $itemId = (int) $item['id'];
            $category = trim((string) $item['category']);
            if ($itemId <= 0 || !in_array($category, $allowedCategories, true)) {
                continue;
            }

            $imageStatement->execute(['item_id' => $itemId]);
            $referenceImagePaths = [];
            while (($referenceImage = $imageStatement->fetchColumn()) !== false) {
                $referenceImagePath = tempnam(sys_get_temp_dir(), 'campus_category_ref_');
                if ($referenceImagePath === false) {
                    throw new RuntimeException('Could not create a temporary reference image file.');
                }
                $temporaryFiles[] = $referenceImagePath;

                if (file_put_contents($referenceImagePath, $referenceImage) === false) {
                    throw new RuntimeException('Could not save a reference image.');
                }

                $referenceImagePaths[] = $referenceImagePath;
            }

            if ($referenceImagePaths === []) {
                continue;
            }

            $references[] = [
                'item_id' => (string) $itemId,
                'category' => $category,
                'images' => $referenceImagePaths,
            ];
        }

        if (count($references) < 3) {
            return [
                'available' => false,
                'message' => 'At least three published reports with photos are needed before image category suggestions are available.',
            ];
        }

        $manifestPath = tempnam(sys_get_temp_dir(), 'campus_category_manifest_');
        if ($manifestPath === false) {
            throw new RuntimeException('Could not create the category recognition manifest.');
        }

        $manifest = json_encode([
            'query' => $queryImagePaths,
            'references' => $references,
        ], JSON_THROW_ON_ERROR);
        if (file_put_contents($manifestPath, $manifest) === false) {
            throw new RuntimeException('Could not write the category recognition manifest.');
        }

        $pythonPath = __DIR__ . DIRECTORY_SEPARATOR . '.venv'
            . DIRECTORY_SEPARATOR . 'Scripts'
            . DIRECTORY_SEPARATOR . 'python.exe';
        $scriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'ai'
            . DIRECTORY_SEPARATOR . 'category_matcher.py';
        $process = proc_open(
            [$pythonPath, $scriptPath, '--manifest', $manifestPath],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes
        );

        if (!is_resource($process)) {
            throw new RuntimeException('Could not start the local image category model.');
        }

        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        $result = json_decode($output, true);

        if ($exitCode !== 0 || !is_array($result) || isset($result['error'])) {
            throw new RuntimeException(
                'Image category recognition failed: '
                . ($result['error'] ?? $errorOutput ?: 'Invalid Python response.')
            );
        }

        if (!is_array($result['suggestion'] ?? null)) {
            return [
                'available' => false,
                'message' => 'The selected photo did not produce a usable category suggestion.',
            ];
        }

        return [
            'available' => true,
            'category' => (string) $result['suggestion']['category'],
            'voteSharePercent' => (int) $result['suggestion']['vote_share_percent'],
            'nearestSimilarityPercent' => (int) $result['suggestion']['nearest_similarity_percent'],
            'neighbors' => (int) $result['suggestion']['neighbors'],
        ];
    } finally {
        foreach ($temporaryFiles as $temporaryFile) {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }

        if ($manifestPath !== null && is_file($manifestPath)) {
            unlink($manifestPath);
        }
    }
}

require_once __DIR__ . '/ai-bridge/random_forest_features.php';

function campus_rf_predict_pairs(array $featureRows): array
{
    if ($featureRows === []) {
        return [];
    }

    $pythonPath = __DIR__ . DIRECTORY_SEPARATOR . '.venv'
        . DIRECTORY_SEPARATOR . 'Scripts'
        . DIRECTORY_SEPARATOR . 'python.exe';

    $scriptPath = __DIR__ . DIRECTORY_SEPARATOR . 'ai'
        . DIRECTORY_SEPARATOR . 'training'
        . DIRECTORY_SEPARATOR . 'predict_random_forest.py';

    $process = proc_open(
        [$pythonPath, $scriptPath],
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ],
        $pipes
    );

    if (!is_resource($process)) {
        throw new RuntimeException('Could not start the Random Forest process.');
    }

    try {
        $input = json_encode($featureRows, JSON_THROW_ON_ERROR);

        fwrite($pipes[0], $input);
        fclose($pipes[0]);

        $output = stream_get_contents($pipes[1]);
        $errorOutput = stream_get_contents($pipes[2]);

        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        $result = json_decode($output, true);

        if (
            $exitCode !== 0
            || !is_array($result)
            || isset($result['error'])
            || !isset($result['predictions'])
            || !is_array($result['predictions'])
            || count($result['predictions']) !== count($featureRows)
        ) {
            throw new RuntimeException(
                'Random Forest prediction failed: '
                . ($result['error'] ?? $errorOutput ?: 'Invalid Python response.')
            );
        }

        return $result['predictions'];
    } catch (Throwable $exception) {
        foreach ($pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }

        proc_close($process);

        throw $exception;
    }
}

function campus_ml_rank_item_matches(array $items, int $limit = 20): array
{ 
    // Try Random Forest ranking first.
    try {
        $lostItems = array_values(array_filter(
            $items,
            static fn (array $item): bool => ($item['item_type'] ?? '') === 'lost'
        ));

        $foundItems = array_values(array_filter(
            $items,
            static fn (array $item): bool => ($item['item_type'] ?? '') === 'found'
        ));

        $imageEmbeddings = campus_ml_image_embeddings($items);

        $pairs = [];
        $featureRows = [];

        foreach ($lostItems as $lost) {
            foreach ($foundItems as $found) {
                $features = campus_rf_extract_features(
                    $lost,
                    $found,
                    $imageEmbeddings
                );

                $pairs[] = [
                    'lost' => $lost,
                    'found' => $found,
                    'features' => $features,
                ];

                $featureRows[] = $features;
            }
        }

        if ($featureRows === []) {
            return [];
        }

        // Predict all candidate pairs in one Python process.
        $predictions = campus_rf_predict_pairs($featureRows);

        $matches = [];

        foreach ($pairs as $index => $pair) {
            $prediction = $predictions[$index];

            // Only display pairs classified as potential matches.
            if ((int) ($prediction['is_match'] ?? 0) !== 1) {
                continue;
            }

            $probability = max(
                0.0,
                min(1.0, (float) $prediction['match_probability'])
            );

            $score = (int) round($probability * 100);
            $features = $pair['features'];
            $brandMismatch = ($features['brand_match'] ?? null) === 0.0;
            $score = campus_rf_apply_brand_mismatch_cap($score, $features['brand_match'] ?? null);

            $reasons = [];

            if (($features['category_match'] ?? 0) === 1.0) {
                $reasons[] = 'same category';
            }

            if (($features['title_similarity'] ?? 0) >= 0.2) {
                $reasons[] = 'similar item words';
            }

            if (($features['description_similarity'] ?? 0) >= 0.2) {
                $reasons[] = 'similar description';
            }

            if (($features['location_similarity'] ?? 0) >= 0.2) {
                $reasons[] = 'similar location';
            }

            if (
                $features['date_difference_days'] !== null
                && $features['date_difference_days'] <= 7
            ) {
                $reasons[] = 'reported within '
                    . $features['date_difference_days']
                    . ' days';
            }

            if (($features['image_similarity'] ?? 0) >= 0.7) {
                $reasons[] = 'similar item images';
            }

            if (($features['brand_match'] ?? null) === 1.0) {
                $reasons[] = 'same brand';
            }

            if (($features['color_match'] ?? null) === 1.0) {
                $reasons[] = 'same color';
            }

            if (($features['size_match'] ?? null) === 1.0) {
                $reasons[] = 'same size';
            }
            if ($brandMismatch) {
                $reasons[] = 'different brands (match score reduced)';
            }

            if ($reasons === []) {
                $reasons[] = 'similar overall report details';
            }

            $matches[] = [
                'score' => $score,
                'confidence' => $score >= 75
                    ? 'high'
                    : ($score >= 50 ? 'medium' : 'low'),
                'reasons' => $reasons,
                'lost' => [
                    'id' => (int) $pair['lost']['id'],
                    'title' => (string) $pair['lost']['title'],
                    'category' => (string) $pair['lost']['category'],
                    'brand' => (string) ($pair['lost']['brand'] ?? ''),
                    'location' => (string) $pair['lost']['location'],
                    'incident_date' => (string) $pair['lost']['incident_date'],
                ],
                'found' => [
                    'id' => (int) $pair['found']['id'],
                    'title' => (string) $pair['found']['title'],
                    'category' => (string) $pair['found']['category'],
                    'brand' => (string) ($pair['found']['brand'] ?? ''),
                    'location' => (string) $pair['found']['location'],
                    'incident_date' => (string) $pair['found']['incident_date'],
                ],
            ];
        }

        usort($matches, static function (array $left, array $right): int {
            return $right['score'] <=> $left['score'];
        });

        return array_slice($matches, 0, max(1, min($limit, 50)));

    } catch (Throwable $exception) {
        error_log('Random Forest matching failed: ' . $exception->getMessage());

        // Continue to the original TF-IDF matching system below.
    }

    $documentCounts = [];
    $documentFrequency = [];
    foreach ($items as $item) {
        $itemId = (int) ($item['id'] ?? 0);
        if ($itemId <= 0) {
            continue;
        }
        $counts = campus_ml_item_term_counts($item);
        $documentCounts[$itemId] = $counts;
        foreach (array_keys($counts) as $term) {
            $documentFrequency[$term] = ($documentFrequency[$term] ?? 0) + 1;
        }
    }

    $documentTotal = max(1, count($documentCounts));
    $idf = [];
    foreach ($documentFrequency as $term => $frequency) {
        $idf[$term] = log(($documentTotal + 1) / ($frequency + 1)) + 1;
    }

    $lostItems = array_values(array_filter($items, static fn (array $item): bool => ($item['item_type'] ?? '') === 'lost'));
    $foundItems = array_values(array_filter($items, static fn (array $item): bool => ($item['item_type'] ?? '') === 'found'));
    $matches = [];
    foreach ($lostItems as $lost) {
        foreach ($foundItems as $found) {
            $match = campus_ml_pair_score($lost, $found, $documentCounts, $idf);
            if ($match['score'] < 25) {
                continue;
            }
            $matches[] = $match;
        }
    }

    usort($matches, static function (array $left, array $right): int {
        return $right['score'] <=> $left['score'];
    });
    return array_slice($matches, 0, max(1, min($limit, 50)));
}

function campus_require_api_role(string $role): array
{
    return campus_require_api_roles([$role]);
}

function campus_role_is_allowed(string $userRole, array $roles): bool
{
    return in_array($userRole, $roles, true)
        || ($userRole === 'staff' && in_array('student', $roles, true))
        || ($userRole === 'super_admin' && in_array('admin', $roles, true));
}

function campus_require_api_roles(array $roles): array
{
    $user = campus_current_user();
    if (!$user) {
        campus_json(['error' => 'Please log in to continue.'], 401);
    }
    if (!campus_role_is_allowed((string) $user['role'], $roles)) {
        campus_json(['error' => 'You do not have permission to access this page.'], 403);
    }
    return $user;
}

function campus_require_page_role(string $role): array
{
    return campus_require_page_roles([$role]);
}

function campus_require_page_roles(array $roles): array
{
    $user = campus_current_user();
    if (!$user) {
        header('Location: index.html');
        exit;
    }
    if (!campus_role_is_allowed((string) $user['role'], $roles)) {
        header('Location: ' . (in_array($user['role'], ['admin', 'super_admin'], true) ? 'admin-dashboard.php' : 'student-overview.php'));
        exit;
    }
    return $user;
}

function campus_record_admin_activity(PDO $database, array $actor, string $eventType, string $details, ?int $targetUserId = null): void
{
    $statement = $database->prepare(
        'INSERT INTO admin_activity (actor_id, actor_role, event_type, details, target_user_id)
         VALUES (:actor_id, :actor_role, :event_type, :details, :target_user_id)'
    );
    $statement->execute([
        'actor_id' => $actor['id'],
        'actor_role' => $actor['role'],
        'event_type' => $eventType,
        'details' => $details,
        'target_user_id' => $targetUserId,
    ]);
}

function campus_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function campus_chat_widget(string $csrfToken): void
{
    ?>
    <aside class="campus-chat" id="campus-chat" aria-label="Campus Finds assistant">
      <button type="button" class="campus-chat-toggle" id="campus-chat-toggle" aria-expanded="false" aria-controls="campus-chat-panel">
        <span class="campus-chat-toggle-icon" aria-hidden="true">✦</span>
        <span>Ask Campus Finds</span>
      </button>
      <section class="campus-chat-panel" id="campus-chat-panel" hidden>
        <header class="campus-chat-header">
          <div class="campus-chat-avatar" aria-hidden="true">✦</div>
          <div>
            <strong>Campus Finds Assistant</strong>
            <span>Lost and found help</span>
          </div>
          <button type="button" class="campus-chat-close" id="campus-chat-close" aria-label="Close chat">×</button>
        </header>
        <div class="campus-chat-messages" id="campus-chat-messages" aria-live="polite">
          <div class="campus-chat-message bot">
            <div class="campus-chat-bubble">Hi! I can help you report, find, or claim an item. What do you need help with?</div>
          </div>
        </div>
        <div class="campus-chat-prompts" id="campus-chat-prompts">
          <button type="button" data-chat-prompt="How do I report a lost item?">Report a lost item</button>
          <button type="button" data-chat-prompt="How do I claim a found item?">Claim a found item</button>
          <button type="button" data-chat-prompt="Show my recent claim status">My claim status</button>
        </div>
        <form class="campus-chat-form" id="campus-chat-form">
          <label class="sr-only" for="campus-chat-input">Message the assistant</label>
          <input id="campus-chat-input" type="text" maxlength="500" autocomplete="off" placeholder="Ask about lost and found..." required>
          <button type="submit" aria-label="Send message">➤</button>
        </form>
      </section>
    </aside>
    <script>
      (() => {
        const chat = document.querySelector("#campus-chat");
        if (!chat) return;
        document.body.appendChild(chat);
        const toggle = chat.querySelector("#campus-chat-toggle");
        const panel = chat.querySelector("#campus-chat-panel");
        const close = chat.querySelector("#campus-chat-close");
        const form = chat.querySelector("#campus-chat-form");
        const input = chat.querySelector("#campus-chat-input");
        const messages = chat.querySelector("#campus-chat-messages");
        const prompts = chat.querySelector("#campus-chat-prompts");
        const csrfToken = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

        const setOpen = (open) => {
          panel.hidden = !open;
          toggle.setAttribute("aria-expanded", String(open));
          if (open) input.focus();
        };
        const appendMessage = (text, sender) => {
          const row = document.createElement("div");
          row.className = `campus-chat-message ${sender}`;
          const bubble = document.createElement("div");
          bubble.className = "campus-chat-bubble";
          bubble.textContent = text;
          row.append(bubble);
          messages.append(row);
          messages.scrollTop = messages.scrollHeight;
        };
        const sendMessage = async (message) => {
          const text = String(message || "").trim();
          if (!text) return;
          appendMessage(text, "user");
          input.value = "";
          prompts.hidden = true;
          appendMessage("Thinking...", "bot thinking");
          try {
            const response = await fetch("api.php?action=chat", {
              method: "POST",
              credentials: "same-origin",
              headers: {
                "Content-Type": "application/json",
                "X-CSRF-Token": csrfToken
              },
              body: JSON.stringify({ message: text })
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.error || "The assistant is unavailable.");
            const thinking = messages.querySelector(".campus-chat-message.thinking");
            if (thinking) thinking.remove();
            appendMessage(result.reply || "I could not generate a reply.", "bot");
          } catch (error) {
            const thinking = messages.querySelector(".campus-chat-message.thinking");
            if (thinking) thinking.remove();
            appendMessage(error.message || "Could not reach the assistant.", "bot");
          }
        };
        toggle.addEventListener("click", () => setOpen(panel.hidden));
        close.addEventListener("click", () => setOpen(false));
        form.addEventListener("submit", (event) => {
          event.preventDefault();
          sendMessage(input.value);
        });
        prompts.addEventListener("click", (event) => {
          const button = event.target.closest("[data-chat-prompt]");
          if (button) sendMessage(button.dataset.chatPrompt);
        });
      })();
    </script>
    <?php
}

function campus_require_csrf(): void
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $provided = $headers['X-CSRF-Token'] ?? $headers['x-csrf-token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($provided) || $expected === '' || !hash_equals($expected, $provided)) {
        campus_json(['error' => 'Your session expired. Refresh the page and try again.'], 419);
    }
}

campus_start_session();
