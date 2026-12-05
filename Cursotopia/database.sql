-- Cursotopia - Script autonomo para MySQL/MariaDB
-- Base local: portal_cursos

CREATE DATABASE IF NOT EXISTS portal_cursos
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE portal_cursos;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(150) NOT NULL,
  email VARCHAR(180) NOT NULL,
  password VARCHAR(255) NOT NULL,
  rol ENUM('student', 'teacher', 'admin') NOT NULL DEFAULT 'student',
  activo TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  bloqueado TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  intentos_fallidos TINYINT UNSIGNED NOT NULL DEFAULT 0,
  foto VARCHAR(255) NULL,
  genero VARCHAR(30) NULL,
  fecha_nacimiento DATE NULL,
  fecha_ingreso DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

SET @usuarios_genero_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'genero'
);
SET @usuarios_genero_sql = IF(
  @usuarios_genero_exists = 0,
  'ALTER TABLE usuarios ADD COLUMN genero VARCHAR(30) NULL AFTER foto',
  'SELECT 1'
);
PREPARE usuarios_genero_stmt FROM @usuarios_genero_sql;
EXECUTE usuarios_genero_stmt;
DEALLOCATE PREPARE usuarios_genero_stmt;

SET @usuarios_fecha_nacimiento_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'fecha_nacimiento'
);
SET @usuarios_fecha_nacimiento_sql = IF(
  @usuarios_fecha_nacimiento_exists = 0,
  'ALTER TABLE usuarios ADD COLUMN fecha_nacimiento DATE NULL AFTER genero',
  'SELECT 1'
);
PREPARE usuarios_fecha_nacimiento_stmt FROM @usuarios_fecha_nacimiento_sql;
EXECUTE usuarios_fecha_nacimiento_stmt;
DEALLOCATE PREPARE usuarios_fecha_nacimiento_stmt;

CREATE TABLE IF NOT EXISTS categorias (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  descripcion VARCHAR(500) NULL,
  creado_por INT UNSIGNED NOT NULL,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  activo TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  UNIQUE KEY uq_categorias_nombre (nombre),
  KEY idx_categorias_creado_por (creado_por),
  CONSTRAINT fk_categorias_creador
    FOREIGN KEY (creado_por) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cursos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  titulo VARCHAR(180) NOT NULL,
  imagen VARCHAR(255) NULL,
  descripcion TEXT NOT NULL,
  costo DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  modalidad_precio ENUM('curso', 'nivel') NOT NULL DEFAULT 'curso',
  categoria_id INT UNSIGNED NOT NULL,
  instructor_id INT UNSIGNED NOT NULL,
  creado_por INT UNSIGNED NOT NULL,
  activo TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  fecha_publicacion DATETIME NULL,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_cursos_categoria (categoria_id),
  KEY idx_cursos_instructor (instructor_id),
  KEY idx_cursos_creado_por (creado_por),
  KEY idx_cursos_activo_publicacion (activo, fecha_publicacion),
  CONSTRAINT fk_cursos_categoria
    FOREIGN KEY (categoria_id) REFERENCES categorias(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_cursos_instructor
    FOREIGN KEY (instructor_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_cursos_creador
    FOREIGN KEY (creado_por) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS niveles (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  curso_id INT UNSIGNED NOT NULL,
  titulo VARCHAR(180) NOT NULL,
  descripcion TEXT NULL,
  numero_orden SMALLINT UNSIGNED NOT NULL,
  costo DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  activo TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_nivel_curso_orden (curso_id, numero_orden),
  KEY idx_niveles_curso_activo (curso_id, activo),
  CONSTRAINT fk_niveles_curso
    FOREIGN KEY (curso_id) REFERENCES cursos(id)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS nivel_contenidos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nivel_id INT UNSIGNED NOT NULL,
  tipo ENUM('texto', 'pdf', 'enlace', 'imagen', 'video') NOT NULL,
  titulo VARCHAR(180) NULL,
  contenido TEXT NULL,
  archivo VARCHAR(255) NULL,
  url VARCHAR(500) NULL,
  numero_orden SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  obligatorio TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_nivel_contenidos_nivel (nivel_id),
  KEY idx_nivel_contenidos_tipo (tipo),
  CONSTRAINT fk_nivel_contenidos_nivel
    FOREIGN KEY (nivel_id) REFERENCES niveles(id)
    ON UPDATE CASCADE
    ON DELETE CASCADE
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inscripciones (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  estudiante_id INT UNSIGNED NOT NULL,
  curso_id INT UNSIGNED NOT NULL,
  nivel_id INT UNSIGNED NULL,
  fecha_inscripcion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  estado ENUM('activa', 'cancelada', 'completada') NOT NULL DEFAULT 'activa',
  fecha_terminacion DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inscripcion_curso_estudiante (estudiante_id, curso_id),
  KEY idx_inscripciones_curso (curso_id),
  KEY idx_inscripciones_nivel (nivel_id),
  KEY idx_inscripciones_estado_fecha (estado, fecha_inscripcion),
  CONSTRAINT fk_inscripciones_estudiante
    FOREIGN KEY (estudiante_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_inscripciones_curso
    FOREIGN KEY (curso_id) REFERENCES cursos(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_inscripciones_nivel
    FOREIGN KEY (nivel_id) REFERENCES niveles(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS avances_nivel (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  inscripcion_id INT UNSIGNED NOT NULL,
  nivel_id INT UNSIGNED NOT NULL,
  estado ENUM('pendiente', 'en_progreso', 'completado') NOT NULL DEFAULT 'pendiente',
  porcentaje TINYINT UNSIGNED NOT NULL DEFAULT 0,
  fecha_inicio DATETIME NULL,
  ultima_fecha_ingreso DATETIME NULL,
  fecha_terminacion DATETIME NULL,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_avance_inscripcion_nivel (inscripcion_id, nivel_id),
  KEY idx_avances_nivel (nivel_id),
  KEY idx_avances_estado (estado),
  CONSTRAINT fk_avances_inscripcion
    FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id)
    ON UPDATE CASCADE
    ON DELETE CASCADE,
  CONSTRAINT fk_avances_nivel
    FOREIGN KEY (nivel_id) REFERENCES niveles(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pagos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  inscripcion_id INT UNSIGNED NOT NULL,
  curso_id INT UNSIGNED NOT NULL,
  nivel_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NOT NULL,
  forma_pago ENUM('stripe', 'paypal', 'transferencia', 'efectivo', 'gratis', 'otra') NOT NULL,
  monto DECIMAL(12,2) UNSIGNED NOT NULL,
  moneda CHAR(3) NOT NULL DEFAULT 'MXN',
  estado ENUM('pendiente', 'confirmado', 'fallido', 'reembolsado') NOT NULL DEFAULT 'pendiente',
  transaccion_externa VARCHAR(255) NULL,
  datos_pasarela TEXT NULL,
  fecha_pago DATETIME NULL,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_pagos_transaccion_externa (transaccion_externa),
  KEY idx_pagos_inscripcion (inscripcion_id),
  KEY idx_pagos_curso (curso_id),
  KEY idx_pagos_nivel (nivel_id),
  KEY idx_pagos_usuario (usuario_id),
  KEY idx_pagos_estado (estado),
  CONSTRAINT fk_pagos_inscripcion
    FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_pagos_curso
    FOREIGN KEY (curso_id) REFERENCES cursos(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_pagos_nivel
    FOREIGN KEY (nivel_id) REFERENCES niveles(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_pagos_usuario
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comentarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  curso_id INT UNSIGNED NOT NULL,
  estudiante_id INT UNSIGNED NOT NULL,
  inscripcion_id INT UNSIGNED NOT NULL,
  comentario TEXT NOT NULL,
  calificacion TINYINT UNSIGNED NOT NULL,
  eliminado TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  causa_eliminacion VARCHAR(500) NULL,
  eliminado_por INT UNSIGNED NULL,
  fecha_eliminacion DATETIME NULL,
  fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_comentario_estudiante_curso (curso_id, estudiante_id),
  KEY idx_comentarios_estudiante (estudiante_id),
  KEY idx_comentarios_inscripcion (inscripcion_id),
  KEY idx_comentarios_eliminado_por (eliminado_por),
  KEY idx_comentarios_curso_visible (curso_id, eliminado),
  KEY idx_comentarios_calificacion (calificacion),
  CONSTRAINT fk_comentarios_curso
    FOREIGN KEY (curso_id) REFERENCES cursos(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_comentarios_estudiante
    FOREIGN KEY (estudiante_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_comentarios_inscripcion
    FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_comentarios_eliminado_por
    FOREIGN KEY (eliminado_por) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mensajes (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  remitente_id INT UNSIGNED NOT NULL,
  destinatario_id INT UNSIGNED NOT NULL,
  curso_id INT UNSIGNED NULL,
  mensaje TEXT NOT NULL,
  fecha_envio DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  leido TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
  fecha_lectura DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_mensajes_conversacion (remitente_id, destinatario_id, fecha_envio),
  KEY idx_mensajes_destinatario_leido (destinatario_id, leido),
  KEY idx_mensajes_curso (curso_id),
  CONSTRAINT fk_mensajes_remitente
    FOREIGN KEY (remitente_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_mensajes_destinatario
    FOREIGN KEY (destinatario_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_mensajes_curso
    FOREIGN KEY (curso_id) REFERENCES cursos(id)
    ON UPDATE CASCADE
    ON DELETE SET NULL
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS certificados (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  inscripcion_id INT UNSIGNED NOT NULL,
  estudiante_id INT UNSIGNED NOT NULL,
  curso_id INT UNSIGNED NOT NULL,
  instructor_id INT UNSIGNED NOT NULL,
  nombre_alumno VARCHAR(150) NOT NULL,
  nombre_curso VARCHAR(180) NOT NULL,
  nombre_certificador VARCHAR(150) NOT NULL,
  fecha_terminacion DATETIME NOT NULL,
  fecha_emision DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  folio VARCHAR(50) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_certificados_inscripcion (inscripcion_id),
  UNIQUE KEY uq_certificados_folio (folio),
  KEY idx_certificados_estudiante (estudiante_id),
  KEY idx_certificados_curso (curso_id),
  KEY idx_certificados_instructor (instructor_id),
  CONSTRAINT fk_certificados_inscripcion
    FOREIGN KEY (inscripcion_id) REFERENCES inscripciones(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_certificados_estudiante
    FOREIGN KEY (estudiante_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_certificados_curso
    FOREIGN KEY (curso_id) REFERENCES cursos(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT,
  CONSTRAINT fk_certificados_instructor
    FOREIGN KEY (instructor_id) REFERENCES usuarios(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
