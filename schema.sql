-- Execute no phpMyAdmin ou cliente MySQL no banco gabr9137_revelacao (opcional:
-- a API também cria as tabelas automaticamente na primeira requisição).

CREATE TABLE IF NOT EXISTS votes (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    choice ENUM('boy','girl') NOT NULL,
    created_at INT UNSIGNED NOT NULL,
    KEY idx_choice (choice)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    message VARCHAR(500) NOT NULL,
    created_at INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
