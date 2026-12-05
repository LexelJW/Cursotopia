-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1:3307:3307
-- Tiempo de generación: 05-12-2026 a las 12:33:04
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `portal_cursos`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `avances_nivel`
--

CREATE TABLE `avances_nivel` (
  `id` int(10) UNSIGNED NOT NULL,
  `inscripcion_id` int(10) UNSIGNED NOT NULL,
  `nivel_id` int(10) UNSIGNED NOT NULL,
  `estado` enum('pendiente','en_progreso','completado') NOT NULL DEFAULT 'pendiente',
  `porcentaje` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `fecha_inicio` datetime DEFAULT NULL,
  `ultima_fecha_ingreso` datetime DEFAULT NULL,
  `fecha_terminacion` datetime DEFAULT NULL,
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `categorias`
--

CREATE TABLE `categorias` (
  `id` int(10) UNSIGNED NOT NULL,
  `nombre` varchar(120) NOT NULL,
  `descripcion` varchar(500) DEFAULT NULL,
  `creado_por` int(10) UNSIGNED NOT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `activo` tinyint(1) UNSIGNED NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `categorias`
--

INSERT INTO `categorias` (`id`, `nombre`, `descripcion`, `creado_por`, `fecha_creacion`, `fecha_actualizacion`, `activo`) VALUES
(1, 'Inglés', 'Aprende todos los niveles de inglés', 3, '2026-12-04 16:55:58', '2026-12-04 16:55:58', 1),
(2, 'Álgebra', 'Matematica avanzada', 3, '2026-12-04 16:56:21', '2026-12-04 16:56:21', 1),
(3, 'Desarrollo Web', 'Aprende a porgramar páginas web', 3, '2026-12-04 16:56:37', '2026-12-04 16:56:37', 1),
(4, 'Dibujo 3D', 'Aprende a dibujar arquitectura 3D', 3, '2026-12-04 16:58:37', '2026-12-04 16:58:37', 1),
(5, 'Mercadotecnia', 'Aprende las bases de una buena mercadotecnia', 3, '2026-12-04 16:59:09', '2026-12-04 16:59:09', 1),
(6, 'Programacion orientada a objetos', 'Aprende la programacion en un ambito diferente', 3, '2026-12-04 17:00:03', '2026-12-04 17:00:03', 1);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `certificados`
--

CREATE TABLE `certificados` (
  `id` int(10) UNSIGNED NOT NULL,
  `inscripcion_id` int(10) UNSIGNED NOT NULL,
  `estudiante_id` int(10) UNSIGNED NOT NULL,
  `curso_id` int(10) UNSIGNED NOT NULL,
  `instructor_id` int(10) UNSIGNED NOT NULL,
  `nombre_alumno` varchar(150) NOT NULL,
  `nombre_curso` varchar(180) NOT NULL,
  `nombre_certificador` varchar(150) NOT NULL,
  `fecha_terminacion` datetime NOT NULL,
  `fecha_emision` datetime NOT NULL DEFAULT current_timestamp(),
  `folio` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `comentarios`
--

CREATE TABLE `comentarios` (
  `id` int(10) UNSIGNED NOT NULL,
  `curso_id` int(10) UNSIGNED NOT NULL,
  `estudiante_id` int(10) UNSIGNED NOT NULL,
  `inscripcion_id` int(10) UNSIGNED NOT NULL,
  `comentario` text NOT NULL,
  `calificacion` tinyint(3) UNSIGNED NOT NULL,
  `eliminado` tinyint(1) UNSIGNED NOT NULL DEFAULT 0,
  `causa_eliminacion` varchar(500) DEFAULT NULL,
  `eliminado_por` int(10) UNSIGNED DEFAULT NULL,
  `fecha_eliminacion` datetime DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `cursos`
--

CREATE TABLE `cursos` (
  `id` int(10) UNSIGNED NOT NULL,
  `titulo` varchar(180) NOT NULL,
  `imagen` varchar(255) DEFAULT NULL,
  `descripcion` text NOT NULL,
  `costo` decimal(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `modalidad_precio` enum('curso','nivel') NOT NULL DEFAULT 'curso',
  `categoria_id` int(10) UNSIGNED NOT NULL,
  `instructor_id` int(10) UNSIGNED NOT NULL,
  `creado_por` int(10) UNSIGNED NOT NULL,
  `activo` tinyint(1) UNSIGNED NOT NULL DEFAULT 1,
  `fecha_publicacion` datetime DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `cursos`
--

INSERT INTO `cursos` (`id`, `titulo`, `imagen`, `descripcion`, `costo`, `modalidad_precio`, `categoria_id`, `instructor_id`, `creado_por`, `activo`, `fecha_publicacion`, `fecha_creacion`, `fecha_actualizacion`) VALUES
(1, 'Programacion', '/Cursotopia/uploads/cursos/05734c2c858b42472711e66d7e1388ac.png', 'Aprende a programar', 250.00, 'curso', 6, 5, 5, 1, '2026-12-04 17:18:56', '2026-12-04 17:18:56', '2026-12-04 17:18:56'),
(2, 'Álgebra II', '/Cursotopia/uploads/cursos/27a843e02e49861589f090dd11678a30.png', 'Aprende el siguiente nivel de la algebra', 300.00, 'curso', 2, 5, 5, 1, '2026-12-04 17:22:21', '2026-12-04 17:22:21', '2026-12-04 17:22:21');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `inscripciones`
--

CREATE TABLE `inscripciones` (
  `id` int(10) UNSIGNED NOT NULL,
  `estudiante_id` int(10) UNSIGNED NOT NULL,
  `curso_id` int(10) UNSIGNED NOT NULL,
  `nivel_id` int(10) UNSIGNED DEFAULT NULL,
  `fecha_inscripcion` datetime NOT NULL DEFAULT current_timestamp(),
  `estado` enum('activa','cancelada','completada') NOT NULL DEFAULT 'activa',
  `fecha_terminacion` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `inscripciones`
--

INSERT INTO `inscripciones` (`id`, `estudiante_id`, `curso_id`, `nivel_id`, `fecha_inscripcion`, `estado`, `fecha_terminacion`) VALUES
(2, 4, 2, NULL, '2026-12-04 18:22:48', 'activa', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `mensajes`
--

CREATE TABLE `mensajes` (
  `id` int(10) UNSIGNED NOT NULL,
  `remitente_id` int(10) UNSIGNED NOT NULL,
  `destinatario_id` int(10) UNSIGNED NOT NULL,
  `curso_id` int(10) UNSIGNED DEFAULT NULL,
  `mensaje` text NOT NULL,
  `fecha_envio` datetime NOT NULL DEFAULT current_timestamp(),
  `leido` tinyint(1) UNSIGNED NOT NULL DEFAULT 0,
  `fecha_lectura` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `mensajes`
--

INSERT INTO `mensajes` (`id`, `remitente_id`, `destinatario_id`, `curso_id`, `mensaje`, `fecha_envio`, `leido`, `fecha_lectura`) VALUES
(1, 4, 5, 2, 'Buenos dias profesor', '2026-12-04 17:27:10', 1, '2026-12-04 17:27:26'),
(2, 5, 4, 2, 'buenos dias alumno', '2026-12-04 17:28:02', 1, '2026-12-04 17:28:06');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `niveles`
--

CREATE TABLE `niveles` (
  `id` int(10) UNSIGNED NOT NULL,
  `curso_id` int(10) UNSIGNED NOT NULL,
  `titulo` varchar(180) NOT NULL,
  `descripcion` text DEFAULT NULL,
  `numero_orden` smallint(5) UNSIGNED NOT NULL,
  `costo` decimal(12,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `activo` tinyint(1) UNSIGNED NOT NULL DEFAULT 1,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `niveles`
--

INSERT INTO `niveles` (`id`, `curso_id`, `titulo`, `descripcion`, `numero_orden`, `costo`, `activo`, `fecha_creacion`, `fecha_actualizacion`) VALUES
(1, 1, 'Principiante', 'Lo básico', 1, 100.00, 1, '2026-12-04 17:18:56', '2026-12-04 17:18:56'),
(2, 2, 'Intermedio', 'nivel 2', 1, 150.00, 1, '2026-12-04 17:22:21', '2026-12-04 17:22:21');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `nivel_contenidos`
--

CREATE TABLE `nivel_contenidos` (
  `id` int(10) UNSIGNED NOT NULL,
  `nivel_id` int(10) UNSIGNED NOT NULL,
  `tipo` enum('texto','pdf','enlace','imagen','video') NOT NULL,
  `titulo` varchar(180) DEFAULT NULL,
  `contenido` text DEFAULT NULL,
  `archivo` varchar(255) DEFAULT NULL,
  `url` varchar(500) DEFAULT NULL,
  `numero_orden` smallint(5) UNSIGNED NOT NULL DEFAULT 1,
  `obligatorio` tinyint(1) UNSIGNED NOT NULL DEFAULT 0,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `nivel_contenidos`
--

INSERT INTO `nivel_contenidos` (`id`, `nivel_id`, `tipo`, `titulo`, `contenido`, `archivo`, `url`, `numero_orden`, `obligatorio`, `fecha_creacion`) VALUES
(1, 1, 'video', 'Video del nivel 1', NULL, NULL, 'https://www.youtube.com/watch?v=as1opL254NA', 1, 1, '2026-12-04 17:18:56'),
(2, 2, 'video', 'Video del nivel 1', NULL, NULL, 'https://www.youtube.com/watch?v=jaIyFnKzKuE', 1, 1, '2026-12-04 17:22:21');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `pagos`
--

CREATE TABLE `pagos` (
  `id` int(10) UNSIGNED NOT NULL,
  `inscripcion_id` int(10) UNSIGNED NOT NULL,
  `curso_id` int(10) UNSIGNED NOT NULL,
  `nivel_id` int(10) UNSIGNED DEFAULT NULL,
  `usuario_id` int(10) UNSIGNED NOT NULL,
  `forma_pago` enum('stripe','paypal','transferencia','efectivo','gratis','otra') NOT NULL,
  `monto` decimal(12,2) UNSIGNED NOT NULL,
  `moneda` char(3) NOT NULL DEFAULT 'MXN',
  `estado` enum('pendiente','confirmado','fallido','reembolsado') NOT NULL DEFAULT 'pendiente',
  `transaccion_externa` varchar(255) DEFAULT NULL,
  `datos_pasarela` text DEFAULT NULL,
  `fecha_pago` datetime DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `pagos`
--

INSERT INTO `pagos` (`id`, `inscripcion_id`, `curso_id`, `nivel_id`, `usuario_id`, `forma_pago`, `monto`, `moneda`, `estado`, `transaccion_externa`, `datos_pasarela`, `fecha_pago`, `fecha_creacion`, `fecha_actualizacion`) VALUES
(2, 2, 2, NULL, 4, 'stripe', 300.00, 'MXN', 'confirmado', 'pi_3Uj6kWDqj7lFVZAi3DbAdIp3', 'Stripe PaymentIntent confirmado', '2026-12-04 18:22:50', '2026-12-04 18:22:48', '2026-12-04 18:22:50');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int(10) UNSIGNED NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `email` varchar(180) NOT NULL,
  `password` varchar(255) NOT NULL,
  `rol` enum('student','teacher','admin') NOT NULL DEFAULT 'student',
  `activo` tinyint(1) UNSIGNED NOT NULL DEFAULT 1,
  `bloqueado` tinyint(1) UNSIGNED NOT NULL DEFAULT 0,
  `intentos_fallidos` tinyint(3) UNSIGNED NOT NULL DEFAULT 0,
  `foto` varchar(255) DEFAULT NULL,
  `genero` varchar(30) DEFAULT NULL,
  `fecha_nacimiento` date DEFAULT NULL,
  `fecha_ingreso` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id`, `nombre`, `email`, `password`, `rol`, `activo`, `bloqueado`, `intentos_fallidos`, `foto`, `genero`, `fecha_nacimiento`, `fecha_ingreso`, `fecha_actualizacion`) VALUES
(1, 'Kevin Infante', 'kevin@gmai.com', '$2y$10$eQqUJdFw9YicKUPdrWWZHeNR107D2tvrxaEApy0Td6pXsLg0WcJd6', 'teacher', 1, 0, 0, '/Cursotopia/img/logo.png', 'Masculino', '1985-02-27', '2026-12-01 04:58:55', '2026-12-01 04:58:55'),
(3, 'Luis perez', 'luis@gmail.com', '$2y$10$iWYdcgn1.tte.XIQcWhgA.UmDSyh8keTP/L1Gme1/SgLhErrpaGHq', 'admin', 1, 0, 0, '/Cursotopia/uploads/avatars/958785c63a16cb780319ffef8db8564c.png', 'Masculino', '1990-02-15', '2026-12-01 05:00:52', '2026-12-01 05:11:10'),
(4, 'Diego Perez', 'diego@gmail.com', '$2y$10$4HMyXNHrMfjrC8ElJvaEXec0OLFZvCQe/H9HfWE/c.hBVHPv.EtH6', 'student', 1, 0, 0, '/Cursotopia/uploads/avatars/39ec17bb772e63310d867160a8141aec.jpg', 'Masculino', '2004-06-08', '2026-12-01 19:25:21', '2026-12-01 19:25:22'),
(5, 'Villa Real', 'villa@gmail.com', '$2y$10$YfjnLPaqv.Z622giwyZuzu6KCreig9xqegW7nLv1ni.R8o0DvBnEy', 'teacher', 1, 0, 0, '/Cursotopia/uploads/avatars/6090b1c7b70e74ccc5425cae55070912.jpg', 'Masculino', '1985-05-20', '2026-12-02 01:26:07', '2026-12-04 17:37:00'),
(6, 'Alumno Prueba Postman', 'alumno.postman@test.com', '$2y$10$ILj6OrVj9k/xVuI/pvhMjOEjIw9wwsk0crTKddfO3KY58nGxzqR9m', 'student', 1, 0, 0, '/Cursotopia/img/logo.png', NULL, NULL, '2026-12-05 04:09:18', '2026-12-05 04:09:18');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `avances_nivel`
--
ALTER TABLE `avances_nivel`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_avance_inscripcion_nivel` (`inscripcion_id`,`nivel_id`),
  ADD KEY `idx_avances_nivel` (`nivel_id`),
  ADD KEY `idx_avances_estado` (`estado`);

--
-- Indices de la tabla `categorias`
--
ALTER TABLE `categorias`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_categorias_nombre` (`nombre`),
  ADD KEY `idx_categorias_creado_por` (`creado_por`);

--
-- Indices de la tabla `certificados`
--
ALTER TABLE `certificados`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_certificados_inscripcion` (`inscripcion_id`),
  ADD UNIQUE KEY `uq_certificados_folio` (`folio`),
  ADD KEY `idx_certificados_estudiante` (`estudiante_id`),
  ADD KEY `idx_certificados_curso` (`curso_id`),
  ADD KEY `idx_certificados_instructor` (`instructor_id`);

--
-- Indices de la tabla `comentarios`
--
ALTER TABLE `comentarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_comentario_estudiante_curso` (`curso_id`,`estudiante_id`),
  ADD KEY `idx_comentarios_estudiante` (`estudiante_id`),
  ADD KEY `idx_comentarios_inscripcion` (`inscripcion_id`),
  ADD KEY `idx_comentarios_eliminado_por` (`eliminado_por`),
  ADD KEY `idx_comentarios_curso_visible` (`curso_id`,`eliminado`),
  ADD KEY `idx_comentarios_calificacion` (`calificacion`);

--
-- Indices de la tabla `cursos`
--
ALTER TABLE `cursos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_cursos_categoria` (`categoria_id`),
  ADD KEY `idx_cursos_instructor` (`instructor_id`),
  ADD KEY `idx_cursos_creado_por` (`creado_por`),
  ADD KEY `idx_cursos_activo_publicacion` (`activo`,`fecha_publicacion`);

--
-- Indices de la tabla `inscripciones`
--
ALTER TABLE `inscripciones`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_inscripcion_curso_estudiante` (`estudiante_id`,`curso_id`),
  ADD KEY `idx_inscripciones_curso` (`curso_id`),
  ADD KEY `idx_inscripciones_nivel` (`nivel_id`),
  ADD KEY `idx_inscripciones_estado_fecha` (`estado`,`fecha_inscripcion`);

--
-- Indices de la tabla `mensajes`
--
ALTER TABLE `mensajes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_mensajes_conversacion` (`remitente_id`,`destinatario_id`,`fecha_envio`),
  ADD KEY `idx_mensajes_destinatario_leido` (`destinatario_id`,`leido`),
  ADD KEY `idx_mensajes_curso` (`curso_id`);

--
-- Indices de la tabla `niveles`
--
ALTER TABLE `niveles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_nivel_curso_orden` (`curso_id`,`numero_orden`),
  ADD KEY `idx_niveles_curso_activo` (`curso_id`,`activo`);

--
-- Indices de la tabla `nivel_contenidos`
--
ALTER TABLE `nivel_contenidos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_nivel_contenidos_nivel` (`nivel_id`),
  ADD KEY `idx_nivel_contenidos_tipo` (`tipo`);

--
-- Indices de la tabla `pagos`
--
ALTER TABLE `pagos`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pagos_transaccion_externa` (`transaccion_externa`),
  ADD KEY `idx_pagos_inscripcion` (`inscripcion_id`),
  ADD KEY `idx_pagos_curso` (`curso_id`),
  ADD KEY `idx_pagos_nivel` (`nivel_id`),
  ADD KEY `idx_pagos_usuario` (`usuario_id`),
  ADD KEY `idx_pagos_estado` (`estado`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_usuarios_email` (`email`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `avances_nivel`
--
ALTER TABLE `avances_nivel`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `categorias`
--
ALTER TABLE `categorias`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT de la tabla `certificados`
--
ALTER TABLE `certificados`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `comentarios`
--
ALTER TABLE `comentarios`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT de la tabla `cursos`
--
ALTER TABLE `cursos`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `inscripciones`
--
ALTER TABLE `inscripciones`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `mensajes`
--
ALTER TABLE `mensajes`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `niveles`
--
ALTER TABLE `niveles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `nivel_contenidos`
--
ALTER TABLE `nivel_contenidos`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `pagos`
--
ALTER TABLE `pagos`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Restricciones para tablas volcadas
--

--
-- Filtros para la tabla `avances_nivel`
--
ALTER TABLE `avances_nivel`
  ADD CONSTRAINT `fk_avances_inscripcion` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripciones` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_avances_nivel` FOREIGN KEY (`nivel_id`) REFERENCES `niveles` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `categorias`
--
ALTER TABLE `categorias`
  ADD CONSTRAINT `fk_categorias_creador` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `certificados`
--
ALTER TABLE `certificados`
  ADD CONSTRAINT `fk_certificados_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_certificados_estudiante` FOREIGN KEY (`estudiante_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_certificados_inscripcion` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripciones` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_certificados_instructor` FOREIGN KEY (`instructor_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `comentarios`
--
ALTER TABLE `comentarios`
  ADD CONSTRAINT `fk_comentarios_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_comentarios_eliminado_por` FOREIGN KEY (`eliminado_por`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_comentarios_estudiante` FOREIGN KEY (`estudiante_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_comentarios_inscripcion` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripciones` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `cursos`
--
ALTER TABLE `cursos`
  ADD CONSTRAINT `fk_cursos_categoria` FOREIGN KEY (`categoria_id`) REFERENCES `categorias` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cursos_creador` FOREIGN KEY (`creado_por`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_cursos_instructor` FOREIGN KEY (`instructor_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `inscripciones`
--
ALTER TABLE `inscripciones`
  ADD CONSTRAINT `fk_inscripciones_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_inscripciones_estudiante` FOREIGN KEY (`estudiante_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_inscripciones_nivel` FOREIGN KEY (`nivel_id`) REFERENCES `niveles` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `mensajes`
--
ALTER TABLE `mensajes`
  ADD CONSTRAINT `fk_mensajes_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_mensajes_destinatario` FOREIGN KEY (`destinatario_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_mensajes_remitente` FOREIGN KEY (`remitente_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE;

--
-- Filtros para la tabla `niveles`
--
ALTER TABLE `niveles`
  ADD CONSTRAINT `fk_niveles_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `nivel_contenidos`
--
ALTER TABLE `nivel_contenidos`
  ADD CONSTRAINT `fk_nivel_contenidos_nivel` FOREIGN KEY (`nivel_id`) REFERENCES `niveles` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Filtros para la tabla `pagos`
--
ALTER TABLE `pagos`
  ADD CONSTRAINT `fk_pagos_curso` FOREIGN KEY (`curso_id`) REFERENCES `cursos` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pagos_inscripcion` FOREIGN KEY (`inscripcion_id`) REFERENCES `inscripciones` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pagos_nivel` FOREIGN KEY (`nivel_id`) REFERENCES `niveles` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pagos_usuario` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
