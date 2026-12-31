-- The previous website's database, with its structure (confirmed by the
-- product owner, E7-2) and INVENTED data only, for LegacyImportTest. Loaded
-- by root into inmobiliaria_legacy_test (local and CI); the application
-- user only gets SELECT on it (database/sql/users.sql). Re-runnable.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

DROP TABLE IF EXISTS properties;
DROP TABLE IF EXISTS projects;
DROP TABLE IF EXISTS agents;
DROP TABLE IF EXISTS blogs;

CREATE TABLE projects (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    city VARCHAR(255) NULL,
    state VARCHAR(255) NULL,
    type ENUM('Campestres', 'Urbanos', 'Turísticos') NULL,
    status ENUM('Vendido', 'Disponible', 'Reservado') NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    property_count INT NULL,
    cover_image LONGTEXT NULL,
    gallery JSON NULL,
    videos JSON NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,
    deleted_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE agents (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NULL,
    phone VARCHAR(255) NULL,
    type ENUM('Interno', 'Externo') NULL,
    bio TEXT NULL,
    facebook VARCHAR(255) NULL,
    instagram VARCHAR(255) NULL,
    linkedin VARCHAR(255) NULL,
    gallery JSON NULL,
    videos JSON NULL,
    profile_picture VARCHAR(255) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Only id, project_id and agent_id are read; the rest stand for the
-- columns that are never imported.
CREATE TABLE properties (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    project_id BIGINT UNSIGNED NULL,
    agent_id BIGINT UNSIGNED NULL,
    code VARCHAR(50) NULL,
    price BIGINT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Never read.
CREATE TABLE blogs (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    body TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO projects (id, name, description, city, state, type, status, is_public, property_count, cover_image, gallery, videos, sort_order, deleted_at) VALUES
(101, 'Parcelación Arrayanes Inventada',
 '<p>Lotes campestres con vista al valle &amp; al río 🌄</p><p>Agua y energía<br>Vías internas</p>',
 'Medellin', 'ANTIOQUIA', 'Campestres', 'Disponible', 1, 6,
 '{"thumbnail":"projects/101/portada-thumb.jpg","medium":"projects/101/portada-medium.jpg","large":"projects/101/portada-large.jpg","original":"projects/101/portada.jpg"}',
 '[{"thumbnail":"projects/101/portada-thumb.jpg","original":"projects/101/portada.jpg"},{"thumbnail":"projects/101/lago-thumb.jpg","large":"projects/101/lago-large.jpg"},{"original":"projects/101/no-existe.jpg"},{"original":"../../fuera.jpg"},{"original":"projects/101/enorme.jpg","large":"projects/101/enorme-large.jpg"}]',
 '["projects/101/recorrido.mp4","https://youtu.be/AbCdEfGhIjK"]',
 2, NULL),
(102, 'Condominio Urbano Inventado',
 'Primera línea del condominio\nSegunda línea del condominio',
 'Ciudad Inventada', 'Antioquia', 'Urbanos', 'Vendido', 0, 2,
 '/storage/projects/102/fachada.jpg',
 NULL,
 '["projects/102/recorrido.mp4"]',
 1, NULL),
(103, 'Refugio Turístico Inventado',
 'Un lugar TurÃ­stico inventado',
 'Bogotá D.C.', 'Bogota, D.C.', 'Turísticos', 'Reservado', 1, NULL,
 '{"original":"https://example.com/storage/projects/103/playa.jpg"}',
 '[]',
 '[]',
 3, NULL),
(104, 'Proyecto Borrado Inventado', NULL, 'Medellín', 'Antioquia', 'Campestres', 'Disponible', 0, 1,
 'projects/104/portada.jpg', NULL, NULL, 0, '2025-01-01 00:00:00');

INSERT INTO agents (id, name, email, phone, type, bio, facebook, instagram, linkedin, gallery, videos, profile_picture, is_active, is_public, sort_order) VALUES
(201, 'Andrea Inventada', 'Andrea.Inventada@example.com', '300 555 0101', 'Interno', 'Asesora con experiencia inventada.',
 'https://www.facebook.com/andrea.inventada', 'instagram.com/andrea.inventada', 'https://www.linkedin.com/in/andrea-inventada',
 '[]', '[]', '{"thumbnail":"agents/201/foto-thumb.jpg","original":"agents/201/foto.jpg"}', 1, 1, 2),
(202, 'Bernardo Inventado', 'no-es-un-correo', '(604) 555 0102', 'Externo', NULL, NULL, NULL, NULL,
 NULL, NULL, 'agents/202/foto.jpg', 1, 0, 1),
(203, 'Carla Inactiva', 'carla.inactiva@example.com', '300 555 0103', 'Interno', NULL, NULL, NULL, NULL,
 NULL, NULL, NULL, 0, 1, 3),
(204, 'Daniel Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado Inventado ', NULL, NULL, 'Externo', NULL, NULL, NULL, NULL, NULL, NULL, NULL, 1, 0, 4),
(205, 'Elena Inventada', NULL, '12345', 'Externo', NULL, NULL, NULL, NULL,
 NULL, NULL, '{"original":"agents/205/no-existe.jpg"}', 1, 0, 5);

INSERT INTO properties (id, project_id, agent_id, code, price) VALUES
(1, 101, 201, 'A-01', 100000000),
(2, 101, 201, 'A-02', 110000000),
(3, 101, 202, 'A-03', 120000000),
(4, 102, 202, 'B-01', 200000000),
(5, 101, 203, 'A-04', 130000000),
(6, NULL, 201, 'X-01', 90000000),
(7, 102, NULL, 'B-02', 210000000),
(8, 104, 201, 'C-01', 80000000),
(9, 103, 205, 'D-01', 150000000);

INSERT INTO blogs (id, title, body) VALUES
(1, 'Artículo inventado', 'Texto inventado del blog.');
