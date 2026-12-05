<?php

class CategoryModel implements CategoryRepositoryInterface {
    private $conn;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function obtenerTodas($includeInactive = false) {
        $where = $includeInactive ? '' : 'WHERE c.activo = 1';
        $stmt = $this->conn->query(
            "SELECT c.id, c.nombre, c.descripcion, c.creado_por, c.fecha_creacion,
                    c.fecha_actualizacion, c.activo, u.nombre AS creador
             FROM categorias c
             INNER JOIN usuarios u ON u.id = c.creado_por
             " . $where . "
             ORDER BY c.nombre"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function guardar($datos, $adminId, $id = null) {
        if (!is_array($datos) || !isset($datos['nombre']) || !is_string($datos['nombre'])) {
            throw new InvalidArgumentException('El nombre de la categoría es obligatorio.');
        }
        $name = trim($datos['nombre']);
        $description = isset($datos['descripcion']) && is_string($datos['descripcion'])
            ? trim($datos['descripcion']) : '';
        if ($name === '' || strlen($name) > 120 || strlen($description) > 500) {
            throw new InvalidArgumentException('El nombre es obligatorio (máximo 120 caracteres) y la descripción no debe exceder 500 caracteres.');
        }

        if ($id === null) {
            $stmt = $this->conn->prepare(
                "INSERT INTO categorias (nombre, descripcion, creado_por, activo)
                 VALUES (:nombre, :descripcion, :creador, 1)"
            );
            $stmt->execute(array(
                ':nombre' => $name,
                ':descripcion' => $description !== '' ? $description : null,
                ':creador' => $adminId
            ));
            return (int)$this->conn->lastInsertId();
        }

        $stmt = $this->conn->prepare(
            "UPDATE categorias SET nombre = :nombre, descripcion = :descripcion
             WHERE id = :id AND activo = 1"
        );
        $stmt->execute(array(
            ':nombre' => $name,
            ':descripcion' => $description !== '' ? $description : null,
            ':id' => $id
        ));
        if ($stmt->rowCount() > 0) {
            return (int)$id;
        }
        return $this->existeActivo($id) ? (int)$id : false;
    }

    public function eliminar($id) {
        $stmt = $this->conn->prepare(
            "UPDATE categorias SET activo = 0 WHERE id = :id AND activo = 1"
        );
        $stmt->execute(array(':id' => $id));
        if ($stmt->rowCount() > 0) {
            return true;
        }
        return $this->existe($id);
    }

    private function existe($id) {
        $stmt = $this->conn->prepare("SELECT id FROM categorias WHERE id = :id");
        $stmt->execute(array(':id' => $id));
        return (bool)$stmt->fetchColumn();
    }

    private function existeActivo($id) {
        $stmt = $this->conn->prepare("SELECT id FROM categorias WHERE id = :id AND activo = 1");
        $stmt->execute(array(':id' => $id));
        return (bool)$stmt->fetchColumn();
    }
}

class LearningModel implements LearningRepositoryInterface {
    private $conn;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function cotizar($userId, $courseId, $levelId = null) {
        $course = $this->obtenerCursoCompra($courseId, true);
        if (!$course) {
            return null;
        }
        $this->validarComprador($course, $userId);
        $level = null;
        if ($course['modalidad_precio'] === 'curso') {
            if ($levelId !== null) {
                throw new InvalidArgumentException('Este curso se compra completo; no selecciones un nivel.');
            }
            $amount = (float)$course['costo'];
        } else {
            if ($levelId === null) {
                throw new InvalidArgumentException('Selecciona el nivel que deseas comprar.');
            }
            $level = $this->obtenerNivelCompra($courseId, $levelId);
            if (!$level) {
                throw new InvalidArgumentException('El nivel seleccionado no está disponible.');
            }
            $amount = (float)$level['costo'];
        }

        return array(
            'curso_id' => (int)$course['id'],
            'nivel_id' => $level ? (int)$level['id'] : null,
            'titulo' => $course['titulo'],
            'modalidad_precio' => $course['modalidad_precio'],
            'monto' => number_format($amount, 2, '.', ''),
            'moneda' => 'MXN'
        );
    }

    public function comprar($userId, $courseId, $levelId, $paymentMethod, $intentId = null, $expectedAmount = null) {
        $this->conn->beginTransaction();
        try {
            $course = $this->obtenerCursoCompra($courseId, true, true);
            if (!$course) {
                throw new InvalidArgumentException('El curso no está disponible para compra.');
            }
            $this->validarComprador($course, $userId);

            if ($course['modalidad_precio'] === 'curso') {
                if ($levelId !== null) {
                    throw new InvalidArgumentException('Este curso se compra completo; no selecciones un nivel.');
                }
                $amount = (float)$course['costo'];
            } else {
                if ($levelId === null) {
                    throw new InvalidArgumentException('Selecciona el nivel que deseas comprar.');
                }
                $level = $this->obtenerNivelCompra($courseId, $levelId, true);
                if (!$level) {
                    throw new InvalidArgumentException('El nivel seleccionado no está disponible.');
                }
                $amount = (float)$level['costo'];
            }
            $quote = array('monto' => number_format($amount, 2, '.', ''));
            if ($expectedAmount !== null
                && (!is_numeric($expectedAmount)
                    || number_format((float)$expectedAmount, 2, '.', '') !== $quote['monto'])) {
                throw new InvalidArgumentException('El precio cambió. Actualiza la página e inténtalo de nuevo.');
            }

            $allowedMethods = $amount <= 0
                ? array('gratis')
                : array('stripe', 'transferencia');
            if (!in_array($paymentMethod, $allowedMethods, true)) {
                throw new InvalidArgumentException(
                    $amount <= 0
                        ? 'La inscripción gratuita debe usar la forma de pago gratis.'
                        : 'Elige Stripe o transferencia bancaria para completar la compra.'
                );
            }
            if ($paymentMethod === 'stripe' && (!is_string($intentId) || $intentId === '')) {
                throw new InvalidArgumentException('Falta el identificador de pago de Stripe.');
            }

            $existing = $this->conn->prepare(
                "SELECT id, estado FROM inscripciones
                 WHERE estudiante_id = :usuario AND curso_id = :curso
                 LIMIT 1 FOR UPDATE"
            );
            $existing->execute(array(':usuario' => $userId, ':curso' => $courseId));
            $enrollment = $existing->fetch(PDO::FETCH_ASSOC);
            if ($enrollment) {
                $enrollmentId = (int)$enrollment['id'];
                if ($enrollment['estado'] === 'cancelada') {
                    $this->conn->prepare(
                        "UPDATE inscripciones SET estado = 'activa', fecha_terminacion = NULL
                         WHERE id = :id"
                    )->execute(array(':id' => $enrollmentId));
                }
            } else {
                $insertEnrollment = $this->conn->prepare(
                    "INSERT INTO inscripciones (estudiante_id, curso_id, nivel_id, estado)
                     VALUES (:usuario, :curso, :nivel, 'activa')"
                );
                $insertEnrollment->execute(array(
                    ':usuario' => $userId,
                    ':curso' => $courseId,
                    ':nivel' => $levelId
                ));
                $enrollmentId = (int)$this->conn->lastInsertId();
            }

            $pendingPayment = $this->conn->prepare(
                "SELECT id FROM pagos
                 WHERE usuario_id = :usuario AND curso_id = :curso
                   AND estado = 'pendiente'
                   AND ((nivel_id IS NULL AND :nivel_is_null = 1) OR nivel_id = :nivel)
                 LIMIT 1 FOR UPDATE"
            );
            $pendingPayment->execute(array(
                ':usuario' => $userId,
                ':curso' => $courseId,
                ':nivel_is_null' => $levelId === null ? 1 : 0,
                ':nivel' => $levelId
            ));
            if ($pendingPayment->fetchColumn()) {
                throw new InvalidArgumentException('Ya existe una compra pendiente para este curso o nivel.');
            }

            $alreadyPaid = $this->conn->prepare(
                "SELECT id FROM pagos
                 WHERE usuario_id = :usuario AND curso_id = :curso
                   AND estado = 'confirmado'
                   AND ((nivel_id IS NULL AND :nivel_is_null = 1) OR nivel_id = :nivel)
                 LIMIT 1"
            );
            $alreadyPaid->execute(array(
                ':usuario' => $userId,
                ':curso' => $courseId,
                ':nivel_is_null' => $levelId === null ? 1 : 0,
                ':nivel' => $levelId
            ));
            if ($alreadyPaid->fetchColumn()) {
                throw new InvalidArgumentException('Esta compra ya está confirmada.');
            }

            $status = $paymentMethod === 'gratis' ? 'confirmado' : 'pendiente';
            $paidAt = $status === 'confirmado' ? date('Y-m-d H:i:s') : null;
            $insertPayment = $this->conn->prepare(
                "INSERT INTO pagos
                 (inscripcion_id, curso_id, nivel_id, usuario_id, forma_pago, monto,
                  moneda, estado, transaccion_externa, datos_pasarela, fecha_pago)
                 VALUES (:inscripcion, :curso, :nivel, :usuario, :forma, :monto,
                         'MXN', :estado, :transaccion, :datos, :fecha_pago)"
            );
            $insertPayment->execute(array(
                ':inscripcion' => $enrollmentId,
                ':curso' => $courseId,
                ':nivel' => $levelId,
                ':usuario' => $userId,
                ':forma' => $paymentMethod,
                ':monto' => $quote['monto'],
                ':estado' => $status,
                ':transaccion' => $intentId,
                ':datos' => $paymentMethod === 'transferencia' ? 'Validación manual pendiente' : null,
                ':fecha_pago' => $paidAt
            ));
            $paymentId = (int)$this->conn->lastInsertId();
            $this->conn->commit();

            return array(
                'inscripcion_id' => $enrollmentId,
                'pago_id' => $paymentId,
                'estado' => $status,
                'monto' => $quote['monto'],
                'moneda' => 'MXN',
                'forma_pago' => $paymentMethod
            );
        } catch (Throwable $exception) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $exception;
        }
    }

    public function obtenerCompraPendiente($userId, $courseId, $levelId) {
        $stmt = $this->conn->prepare(
            "SELECT id, usuario_id, curso_id, nivel_id, forma_pago, monto, moneda,
                    transaccion_externa, fecha_creacion
             FROM pagos
             WHERE usuario_id = :usuario AND curso_id = :curso
               AND estado = 'pendiente'
               AND ((nivel_id IS NULL AND :nivel_is_null = 1) OR nivel_id = :nivel)
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute(array(
            ':usuario' => $userId,
            ':curso' => $courseId,
            ':nivel_is_null' => $levelId === null ? 1 : 0,
            ':nivel' => $levelId
        ));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function marcarPagoFallido($paymentId) {
        $stmt = $this->conn->prepare(
            "UPDATE pagos SET estado = 'fallido'
             WHERE id = :id AND forma_pago = 'stripe' AND estado = 'pendiente'"
        );
        $stmt->execute(array(':id' => $paymentId));
        return $stmt->rowCount() > 0;
    }

    public function obtenerCompraStripe($userId, $intentId) {
        $stmt = $this->conn->prepare(
            "SELECT p.id, p.usuario_id, p.curso_id, p.nivel_id, p.monto, p.moneda,
                    p.estado, i.id AS inscripcion_id
             FROM pagos p
             INNER JOIN inscripciones i ON i.id = p.inscripcion_id
             WHERE p.transaccion_externa = :intent
               AND p.usuario_id = :usuario
               AND p.forma_pago = 'stripe'
             LIMIT 1"
        );
        $stmt->execute(array(':intent' => $intentId, ':usuario' => $userId));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function confirmarStripe($paymentId) {
        $stmt = $this->conn->prepare(
            "UPDATE pagos
             SET estado = 'confirmado', fecha_pago = CURRENT_TIMESTAMP,
                 datos_pasarela = 'Stripe PaymentIntent confirmado'
             WHERE id = :id AND forma_pago = 'stripe' AND estado = 'pendiente'"
        );
        $stmt->execute(array(':id' => $paymentId));
        if ($stmt->rowCount() > 0) {
            return true;
        }
        $check = $this->conn->prepare(
            "SELECT id FROM pagos WHERE id = :id AND forma_pago = 'stripe' AND estado = 'confirmado'"
        );
        $check->execute(array(':id' => $paymentId));
        return (bool)$check->fetchColumn();
    }

    public function listarTransferenciasPendientes() {
        $stmt = $this->conn->query(
            "SELECT p.id, p.curso_id, p.nivel_id, p.usuario_id, p.monto, p.moneda,
                    p.fecha_creacion, u.nombre AS estudiante, u.email,
                    c.titulo AS curso, n.titulo AS nivel
             FROM pagos p
             INNER JOIN usuarios u ON u.id = p.usuario_id
             INNER JOIN cursos c ON c.id = p.curso_id
             LEFT JOIN niveles n ON n.id = p.nivel_id
             WHERE p.forma_pago = 'transferencia' AND p.estado = 'pendiente'
             ORDER BY p.fecha_creacion"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function confirmarTransferencia($paymentId) {
        $stmt = $this->conn->prepare(
            "UPDATE pagos
             SET estado = 'confirmado', fecha_pago = CURRENT_TIMESTAMP,
                 datos_pasarela = 'Transferencia validada por administrador'
             WHERE id = :id AND forma_pago = 'transferencia' AND estado = 'pendiente'"
        );
        $stmt->execute(array(':id' => $paymentId));
        return $stmt->rowCount() > 0;
    }

    public function obtenerVentasInstructor($instructorId) {
        $stmt = $this->conn->prepare(
            "SELECT p.id AS pago_id, p.monto, p.moneda, p.forma_pago, p.fecha_pago,
                    c.id AS curso_id, c.titulo AS curso, c.activo AS curso_activo,
                    n.titulo AS nivel, u.nombre AS estudiante, u.email
             FROM pagos p
             INNER JOIN cursos c ON c.id = p.curso_id
             INNER JOIN usuarios u ON u.id = p.usuario_id
             LEFT JOIN niveles n ON n.id = p.nivel_id
             WHERE c.instructor_id = :instructor
               AND p.estado = 'confirmado' AND p.monto > 0
             ORDER BY p.fecha_pago DESC, p.id DESC"
        );
        $stmt->execute(array(':instructor' => $instructorId));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerKardex($userId, $filters) {
        $filters = $this->validarFiltrosReporte($filters);
        $where = array('i.estudiante_id = :usuario');
        $params = array(':usuario' => $userId);
        $this->aplicarFiltrosReporte(
            $where,
            $params,
            $filters,
            'c',
            'c.categoria_id',
            'i.fecha_inscripcion',
            'k'
        );
        if ($filters['terminados'] === 'terminados') {
            $where[] = "i.estado = 'completada'";
        }

        $stmt = $this->conn->prepare(
            "SELECT i.id AS inscripcion_id, i.estado AS estado_inscripcion,
                    i.fecha_inscripcion, i.fecha_terminacion,
                    c.id AS curso_id, c.titulo, c.activo AS curso_activo,
                    cat.nombre AS categoria,
                    COUNT(DISTINCT n.id) AS total_niveles,
                    COUNT(DISTINCT CASE WHEN a.estado = 'completado' THEN n.id END) AS niveles_completados,
                    MAX(a.ultima_fecha_ingreso) AS ultima_fecha_ingreso
             FROM inscripciones i
             INNER JOIN cursos c ON c.id = i.curso_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             LEFT JOIN niveles n ON n.curso_id = c.id AND n.activo = 1
             LEFT JOIN avances_nivel a ON a.inscripcion_id = i.id AND a.nivel_id = n.id
             WHERE " . implode(' AND ', $where) . "
             GROUP BY i.id, i.estado, i.fecha_inscripcion, i.fecha_terminacion,
                      c.id, c.titulo, c.activo, cat.nombre
             ORDER BY i.fecha_inscripcion DESC"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $total = (int)$row['total_niveles'];
            $completed = (int)$row['niveles_completados'];
            $row['progreso'] = $total > 0 ? (int)round($completed * 100 / $total) : 0;
        }
        unset($row);
        return $rows;
    }

    public function obtenerReporteVentasInstructor($instructorId, $filters) {
        $filters = $this->validarFiltrosReporte($filters);
        $where = array('c.instructor_id = :instructor');
        $params = array(':instructor' => $instructorId);
        $this->aplicarFiltrosReporte(
            $where,
            $params,
            $filters,
            'c',
            'c.categoria_id',
            'p.fecha_creacion',
            'v'
        );

        $stmt = $this->conn->prepare(
            "SELECT i.id AS inscripcion_id, i.fecha_inscripcion, i.estado AS estado_inscripcion,
                    c.id AS curso_id, c.titulo AS curso, c.activo AS curso_activo,
                    cat.nombre AS categoria,
                    u.id AS estudiante_id, u.nombre AS estudiante, u.email,
                    COALESCE((
                      SELECT ROUND(AVG(COALESCE(a.porcentaje, 0)), 2)
                      FROM niveles na
                      LEFT JOIN avances_nivel a
                        ON a.nivel_id = na.id AND a.inscripcion_id = i.id
                      WHERE na.curso_id = c.id AND na.activo = 1
                    ), 0) AS avance_promedio,
                    COALESCE((
                      SELECT MAX(nc.numero_orden)
                      FROM avances_nivel ac
                      INNER JOIN niveles nc ON nc.id = ac.nivel_id AND nc.activo = 1
                      WHERE ac.inscripcion_id = i.id AND ac.porcentaje > 0
                    ), 0) AS nivel_actual,
                    p.id AS pago_id, p.forma_pago, p.monto, p.fecha_pago,
                    np.titulo AS nivel_pagado
             FROM inscripciones i
             INNER JOIN cursos c ON c.id = i.curso_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             INNER JOIN usuarios u ON u.id = i.estudiante_id
             LEFT JOIN pagos p ON p.inscripcion_id = i.id AND p.estado = 'confirmado'
             LEFT JOIN niveles np ON np.id = p.nivel_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY c.titulo, u.nombre, i.fecha_inscripcion, p.fecha_pago"
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerMisCursos($userId) {
        $stmt = $this->conn->prepare(
            "SELECT i.id AS inscripcion_id, i.estado AS estado_inscripcion,
                    i.fecha_inscripcion, i.fecha_terminacion,
                    c.id AS curso_id, c.titulo, c.imagen, c.modalidad_precio,
                    c.activo AS curso_activo, cat.nombre AS categoria,
                    u.nombre AS instructor,
                    COUNT(DISTINCT n.id) AS total_niveles,
                    COUNT(DISTINCT CASE WHEN a.estado = 'completado' THEN n.id END) AS niveles_completados,
                    COALESCE(MAX(a.ultima_fecha_ingreso), i.fecha_inscripcion) AS ultima_fecha_ingreso,
                    cert.id AS certificado_id,
                    (SELECT COALESCE(SUM(p2.monto), 0) FROM pagos p2
                     WHERE p2.inscripcion_id = i.id AND p2.estado = 'pendiente') AS pago_pendiente
             FROM inscripciones i
             INNER JOIN cursos c ON c.id = i.curso_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             INNER JOIN usuarios u ON u.id = c.instructor_id
             LEFT JOIN niveles n ON n.curso_id = c.id AND n.activo = 1
             LEFT JOIN avances_nivel a ON a.inscripcion_id = i.id AND a.nivel_id = n.id
             LEFT JOIN certificados cert ON cert.inscripcion_id = i.id
             WHERE i.estudiante_id = :usuario
             GROUP BY i.id, i.estado, i.fecha_inscripcion, i.fecha_terminacion,
                      c.id, c.titulo, c.imagen, c.modalidad_precio, c.activo,
                      cat.nombre, u.nombre, cert.id
             ORDER BY i.fecha_inscripcion DESC"
        );
        $stmt->execute(array(':usuario' => $userId));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $total = (int)$row['total_niveles'];
            $completed = (int)$row['niveles_completados'];
            $row['progreso'] = $total > 0 ? (int)round($completed * 100 / $total) : 0;
        }
        unset($row);
        return $rows;
    }

    public function obtenerCursoInscrito($userId, $courseId) {
        $stmt = $this->conn->prepare(
            "SELECT c.id, c.titulo, c.imagen, c.descripcion, c.costo,
                    c.modalidad_precio, c.activo AS curso_activo, c.instructor_id,
                    cat.nombre AS categoria, u.nombre AS instructor,
                    i.id AS inscripcion_id, i.estado AS estado_inscripcion,
                    i.fecha_inscripcion
             FROM inscripciones i
             INNER JOIN cursos c ON c.id = i.curso_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             INNER JOIN usuarios u ON u.id = c.instructor_id
             WHERE i.estudiante_id = :usuario AND c.id = :curso
               AND i.estado IN ('activa', 'completada')
             LIMIT 1"
        );
        $stmt->execute(array(':usuario' => $userId, ':curso' => $courseId));
        $course = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$course) {
            return null;
        }

        $levels = $this->conn->prepare(
            "SELECT n.id, n.titulo, n.descripcion, n.numero_orden, n.costo,
                    a.estado AS estado_avance, a.porcentaje,
                    a.ultima_fecha_ingreso,
                    CASE WHEN EXISTS (
                      SELECT 1 FROM pagos p
                      WHERE p.inscripcion_id = :inscripcion AND p.estado = 'confirmado'
                               AND (
                                 (c.modalidad_precio = 'curso' AND p.nivel_id IS NULL)
                                 OR (c.modalidad_precio = 'nivel' AND p.nivel_id = n.id)
                               )
                    ) THEN 1 ELSE 0 END AS accesible
             FROM niveles n
                    INNER JOIN cursos c ON c.id = n.curso_id
             LEFT JOIN avances_nivel a ON a.nivel_id = n.id AND a.inscripcion_id = :inscripcion_avance
             WHERE n.curso_id = :curso AND n.activo = 1
             ORDER BY n.numero_orden"
        );
        $levels->execute(array(
            ':inscripcion' => $course['inscripcion_id'],
            ':inscripcion_avance' => $course['inscripcion_id'],
            ':curso' => $courseId
        ));
        $course['niveles'] = $levels->fetchAll(PDO::FETCH_ASSOC);
        return $course;
    }

    public function obtenerNivelInscrito($userId, $courseId, $levelId) {
        $course = $this->obtenerCursoInscrito($userId, $courseId);
        if (!$course) {
            return null;
        }

        $level = null;
        foreach ($course['niveles'] as $candidate) {
            if ((int)$candidate['id'] === (int)$levelId) {
                $level = $candidate;
                break;
            }
        }
        if (!$level || (int)$level['accesible'] !== 1) {
            return null;
        }

        $contents = $this->conn->prepare(
            "SELECT id, tipo, titulo, contenido, archivo, url, numero_orden
             FROM nivel_contenidos WHERE nivel_id = :nivel ORDER BY numero_orden, id"
        );
        $contents->execute(array(':nivel' => $levelId));
        $level['contenidos'] = $contents->fetchAll(PDO::FETCH_ASSOC);
        $level['curso_id'] = (int)$courseId;
        $level['curso_titulo'] = $course['titulo'];
        $level['inscripcion_id'] = (int)$course['inscripcion_id'];
        return $level;
    }

    public function guardarAvance($userId, $courseId, $levelId, $percentage) {
        $percentage = filter_var($percentage, FILTER_VALIDATE_INT);
        if ($percentage === false || $percentage < 0 || $percentage > 100) {
            throw new InvalidArgumentException('El porcentaje debe ser un entero entre 0 y 100.');
        }
        $level = $this->obtenerNivelInscrito($userId, $courseId, $levelId);
        if (!$level) {
            throw new InvalidArgumentException('No tienes acceso a este nivel.');
        }
        $enrollmentId = (int)$level['inscripcion_id'];
        $state = $percentage >= 100 ? 'completado' : 'en_progreso';

        $this->conn->beginTransaction();
        try {
            $save = $this->conn->prepare(
                "INSERT INTO avances_nivel
                 (inscripcion_id, nivel_id, estado, porcentaje, fecha_inicio,
                  ultima_fecha_ingreso, fecha_terminacion)
                 VALUES (:inscripcion, :nivel, :estado, :porcentaje,
                         CURRENT_TIMESTAMP, CURRENT_TIMESTAMP,
                         IF(:porcentaje_fecha = 100, CURRENT_TIMESTAMP, NULL))
                 ON DUPLICATE KEY UPDATE
                   estado = IF(GREATEST(porcentaje, VALUES(porcentaje)) = 100, 'completado', 'en_progreso'),
                   porcentaje = GREATEST(porcentaje, VALUES(porcentaje)),
                   ultima_fecha_ingreso = CURRENT_TIMESTAMP,
                   fecha_terminacion = IF(GREATEST(porcentaje, VALUES(porcentaje)) = 100,
                                          COALESCE(fecha_terminacion, CURRENT_TIMESTAMP), fecha_terminacion)"
            );
            $save->execute(array(
                ':inscripcion' => $enrollmentId,
                ':nivel' => $levelId,
                ':estado' => $state,
                ':porcentaje' => $percentage,
                ':porcentaje_fecha' => $percentage
            ));

            $count = $this->conn->prepare(
                "SELECT COUNT(n.id) AS total,
                        SUM(CASE WHEN a.estado = 'completado' THEN 1 ELSE 0 END) AS completados
                 FROM niveles n
                 LEFT JOIN avances_nivel a
                   ON a.nivel_id = n.id AND a.inscripcion_id = :inscripcion
                 WHERE n.curso_id = :curso AND n.activo = 1"
            );
            $count->execute(array(':inscripcion' => $enrollmentId, ':curso' => $courseId));
            $completion = $count->fetch(PDO::FETCH_ASSOC);
            $certificateId = null;
            if ((int)$completion['total'] > 0
                && (int)$completion['total'] === (int)$completion['completados']) {
                $this->conn->prepare(
                    "UPDATE inscripciones
                     SET estado = 'completada', fecha_terminacion = COALESCE(fecha_terminacion, CURRENT_TIMESTAMP)
                     WHERE id = :id"
                )->execute(array(':id' => $enrollmentId));
                $certificateId = $this->emitirCertificado($enrollmentId, $userId, $courseId);
            }
            $this->conn->commit();

            return array(
                'porcentaje' => (int)$percentage,
                'estado' => $state,
                'certificado_id' => $certificateId
            );
        } catch (Throwable $exception) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $exception;
        }
    }

    public function obtenerCertificado($userId, $certificateId) {
        $stmt = $this->conn->prepare(
            "SELECT id, nombre_alumno, nombre_curso, nombre_certificador,
                    fecha_terminacion, fecha_emision, folio
             FROM certificados
             WHERE id = :certificado AND estudiante_id = :usuario
             LIMIT 1"
        );
        $stmt->execute(array(':certificado' => $certificateId, ':usuario' => $userId));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function obtenerCursoCompra($courseId, $mustBeActive, $forUpdate = false) {
        $where = $mustBeActive ? 'AND c.activo = 1' : '';
        $stmt = $this->conn->prepare(
            "SELECT c.id, c.titulo, c.costo, c.modalidad_precio, c.instructor_id
             FROM cursos c
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             WHERE c.id = :id AND cat.activo = 1
               AND c.fecha_publicacion IS NOT NULL " . $where . " LIMIT 1"
                . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute(array(':id' => $courseId));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function validarComprador($course, $userId) {
        if ((int)$course['instructor_id'] === (int)$userId) {
            throw new InvalidArgumentException('No puedes comprar ni inscribirte a tu propio curso.');
        }
    }

    private function obtenerNivelCompra($courseId, $levelId, $forUpdate = false) {
        $stmt = $this->conn->prepare(
            "SELECT id, curso_id, costo FROM niveles
             WHERE id = :nivel AND curso_id = :curso AND activo = 1
             LIMIT 1" . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $stmt->execute(array(':nivel' => $levelId, ':curso' => $courseId));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function validarFiltrosReporte($filters) {
        if (!is_array($filters)) {
            throw new InvalidArgumentException('Los filtros del reporte no son válidos.');
        }
        foreach (array('desde', 'hasta') as $field) {
            if (isset($filters[$field]) && $filters[$field] !== '') {
                $date = $filters[$field];
                if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)
                    || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
                    throw new InvalidArgumentException('Las fechas deben tener formato válido AAAA-MM-DD.');
                }
            }
        }
        $from = isset($filters['desde']) ? $filters['desde'] : '';
        $to = isset($filters['hasta']) ? $filters['hasta'] : '';
        if ($from !== '' && $to !== '' && $from > $to) {
            throw new InvalidArgumentException('La fecha inicial no puede ser posterior a la fecha final.');
        }

        $category = isset($filters['categoria_id']) ? $filters['categoria_id'] : '';
        if ($category !== '') {
            if (!is_string($category) && !is_int($category)) {
                throw new InvalidArgumentException('La categoría seleccionada no es válida.');
            }
            $category = filter_var((string)$category, FILTER_VALIDATE_INT);
            if ($category === false || $category < 1) {
                throw new InvalidArgumentException('La categoría seleccionada no es válida.');
            }
        }

        $active = isset($filters['activo']) ? $filters['activo'] : 'todos';
        $completed = isset($filters['terminados']) ? $filters['terminados'] : 'todos';
        if (!in_array($active, array('todos', 'activos'), true)
            || !in_array($completed, array('todos', 'terminados'), true)) {
            throw new InvalidArgumentException('Los filtros de estado no son válidos.');
        }
        return array(
            'desde' => $from,
            'hasta' => $to,
            'categoria_id' => $category === '' ? '' : (int)$category,
            'activo' => $active,
            'terminados' => $completed
        );
    }

    private function aplicarFiltrosReporte(&$where, &$params, $filters, $courseAlias, $categoryColumn, $dateColumn, $prefix) {
        if ($filters['desde'] !== '') {
            $key = ':' . $prefix . '_desde';
            $where[] = $dateColumn . ' >= ' . $key;
            $params[$key] = $filters['desde'] . ' 00:00:00';
        }
        if ($filters['hasta'] !== '') {
            $key = ':' . $prefix . '_hasta';
            $where[] = $dateColumn . ' < DATE_ADD(' . $key . ', INTERVAL 1 DAY)';
            $params[$key] = $filters['hasta'];
        }
        if ($filters['categoria_id'] !== '') {
            $key = ':' . $prefix . '_categoria';
            $where[] = $categoryColumn . ' = ' . $key;
            $params[$key] = $filters['categoria_id'];
        }
        if ($filters['activo'] === 'activos') {
            $where[] = $courseAlias . '.activo = 1';
        }
    }

    private function emitirCertificado($enrollmentId, $userId, $courseId) {
        $stmt = $this->conn->prepare(
            "SELECT u.nombre AS alumno, c.titulo AS curso, i.id AS instructor_id,
                    i.nombre AS instructor,
                    e.fecha_terminacion
             FROM inscripciones e
             INNER JOIN usuarios u ON u.id = e.estudiante_id
             INNER JOIN cursos c ON c.id = e.curso_id
             INNER JOIN usuarios i ON i.id = c.instructor_id
             WHERE e.id = :inscripcion AND e.estudiante_id = :usuario AND c.id = :curso"
        );
        $stmt->execute(array(
            ':inscripcion' => $enrollmentId,
            ':usuario' => $userId,
            ':curso' => $courseId
        ));
        $data = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$data) {
            throw new RuntimeException('No se pudo obtener la información para emitir el certificado.');
        }

        $insert = $this->conn->prepare(
            "INSERT INTO certificados
             (inscripcion_id, estudiante_id, curso_id, instructor_id, nombre_alumno,
              nombre_curso, nombre_certificador, fecha_terminacion, folio)
             VALUES (:inscripcion, :usuario, :curso, :instructor, :alumno,
                     :nombre_curso, :certificador, :terminacion, :folio)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)"
        );
        $folio = 'CUR-' . strtoupper(bin2hex(random_bytes(6)));
        $insert->execute(array(
            ':inscripcion' => $enrollmentId,
            ':usuario' => $userId,
            ':curso' => $courseId,
            ':instructor' => (int)$data['instructor_id'],
            ':alumno' => $data['alumno'],
            ':nombre_curso' => $data['curso'],
            ':certificador' => $data['instructor'],
            ':terminacion' => $data['fecha_terminacion'],
            ':folio' => $folio
        ));
        return (int)$this->conn->lastInsertId();
    }

}

class CommentModel implements CommentRepositoryInterface {
    private $conn;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function obtenerPorCurso($courseId) {
        $summary = $this->conn->prepare(
            "SELECT AVG(calificacion) AS promedio, COUNT(*) AS cantidad
             FROM comentarios WHERE curso_id = :curso AND eliminado = 0"
        );
        $summary->execute(array(':curso' => $courseId));
        $stats = $summary->fetch(PDO::FETCH_ASSOC);

        $stmt = $this->conn->prepare(
            "SELECT cm.id, cm.estudiante_id, cm.fecha_creacion, cm.eliminado,
                    CASE WHEN cm.eliminado = 1
                         THEN 'Comentario eliminado por administración.'
                         ELSE cm.comentario END AS comentario,
                    CASE WHEN cm.eliminado = 1 THEN NULL ELSE cm.calificacion END AS calificacion,
                    u.nombre AS estudiante, u.foto AS avatar
             FROM comentarios cm
             INNER JOIN usuarios u ON u.id = cm.estudiante_id
             WHERE cm.curso_id = :curso
             ORDER BY cm.fecha_creacion DESC, cm.id DESC"
        );
        $stmt->execute(array(':curso' => $courseId));
        return array(
            'promedio' => $stats['promedio'] === null ? null : round((float)$stats['promedio'], 2),
            'cantidad' => (int)$stats['cantidad'],
            'comentarios' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    public function puedeComentar($userId, $courseId) {
        $stmt = $this->conn->prepare(
            "SELECT i.id
             FROM inscripciones i
             WHERE i.estudiante_id = :usuario AND i.curso_id = :curso
               AND i.estado = 'completada'
               AND NOT EXISTS (
                 SELECT 1 FROM comentarios cm
                 WHERE cm.estudiante_id = i.estudiante_id AND cm.curso_id = i.curso_id
               )
             LIMIT 1"
        );
        $stmt->execute(array(':usuario' => $userId, ':curso' => $courseId));
        return (bool)$stmt->fetchColumn();
    }

    public function guardar($userId, $courseId, $comment, $rating) {
        if (!is_string($comment)) {
            throw new InvalidArgumentException('El comentario debe ser texto.');
        }
        $comment = trim($comment);
        $rating = filter_var($rating, FILTER_VALIDATE_INT);
        if ($comment === '' || strlen($comment) > 5000) {
            throw new InvalidArgumentException('Escribe un comentario de hasta 5000 caracteres.');
        }
        if ($rating === false || $rating < 1 || $rating > 5) {
            throw new InvalidArgumentException('La calificación debe ser de 1 a 5 estrellas.');
        }
        if (!$this->puedeComentar($userId, $courseId)) {
            throw new InvalidArgumentException('Solo puedes reseñar una vez un curso que hayas terminado.');
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO comentarios (curso_id, estudiante_id, inscripcion_id, comentario, calificacion)
             SELECT :curso, i.estudiante_id, i.id, :comentario, :calificacion
             FROM inscripciones i
             WHERE i.curso_id = :curso_inscripcion
               AND i.estudiante_id = :usuario AND i.estado = 'completada'
             LIMIT 1"
        );
        $stmt->execute(array(
            ':curso' => $courseId,
            ':comentario' => $comment,
            ':calificacion' => $rating,
            ':curso_inscripcion' => $courseId,
            ':usuario' => $userId
        ));
        return (int)$this->conn->lastInsertId();
    }

    public function listarAdmin() {
        $stmt = $this->conn->query(
            "SELECT cm.id, cm.curso_id, cm.estudiante_id, cm.comentario,
                    cm.calificacion, cm.eliminado, cm.causa_eliminacion,
                    cm.fecha_creacion, cm.fecha_eliminacion,
                    c.titulo AS curso, u.nombre AS estudiante
             FROM comentarios cm
             INNER JOIN cursos c ON c.id = cm.curso_id
             INNER JOIN usuarios u ON u.id = cm.estudiante_id
             ORDER BY cm.eliminado ASC, cm.fecha_creacion DESC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function eliminar($commentId, $adminId, $cause) {
        if (!is_string($cause)) {
            throw new InvalidArgumentException('La causa de eliminación es obligatoria.');
        }
        $cause = trim($cause);
        if ($cause === '' || strlen($cause) > 500) {
            throw new InvalidArgumentException('La causa debe tener entre 1 y 500 caracteres.');
        }
        $stmt = $this->conn->prepare(
            "UPDATE comentarios
             SET eliminado = 1, causa_eliminacion = :causa,
                 eliminado_por = :admin, fecha_eliminacion = CURRENT_TIMESTAMP
             WHERE id = :id AND eliminado = 0"
        );
        $stmt->execute(array(':causa' => $cause, ':admin' => $adminId, ':id' => $commentId));
        return $stmt->rowCount() > 0;
    }
}

class MessageModel implements MessageRepositoryInterface {
    private $conn;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function obtenerConversacion($userId, $otherUserId, $courseId) {
        $course = $this->validarRelacion($userId, $otherUserId, $courseId);
        $other = $this->conn->prepare(
            "SELECT id, nombre, foto FROM usuarios WHERE id = :id AND activo = 1 LIMIT 1"
        );
        $other->execute(array(':id' => $otherUserId));
        $participant = $other->fetch(PDO::FETCH_ASSOC);
        if (!$participant) {
            throw new InvalidArgumentException('No se encontró al usuario de esta conversación.');
        }

        $markRead = $this->conn->prepare(
            "UPDATE mensajes SET leido = 1, fecha_lectura = CURRENT_TIMESTAMP
             WHERE curso_id = :curso AND remitente_id = :otro
               AND destinatario_id = :usuario AND leido = 0"
        );
        $markRead->execute(array(
            ':curso' => $courseId,
            ':otro' => $otherUserId,
            ':usuario' => $userId
        ));

        $messages = $this->conn->prepare(
            "SELECT m.id, m.remitente_id, m.destinatario_id, m.mensaje,
                    m.fecha_envio, m.leido,
                    r.nombre AS remitente, r.foto AS avatar_remitente,
                    d.nombre AS destinatario, d.foto AS avatar_destinatario
             FROM mensajes m
             INNER JOIN usuarios r ON r.id = m.remitente_id
             INNER JOIN usuarios d ON d.id = m.destinatario_id
             WHERE m.curso_id = :curso
               AND ((m.remitente_id = :usuario AND m.destinatario_id = :otro)
                 OR (m.remitente_id = :otro_inverso AND m.destinatario_id = :usuario_inverso))
             ORDER BY m.fecha_envio ASC, m.id ASC"
        );
        $messages->execute(array(
            ':curso' => $courseId,
            ':usuario' => $userId,
            ':otro' => $otherUserId,
            ':otro_inverso' => $otherUserId,
            ':usuario_inverso' => $userId
        ));
        return array(
            'curso' => $course['titulo'],
            'participante' => $participant,
            'mensajes' => $messages->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    public function obtenerBandeja($userId) {
        $roleStmt = $this->conn->prepare("SELECT rol FROM usuarios WHERE id = :id AND activo = 1");
        $roleStmt->execute(array(':id' => $userId));
        $role = $roleStmt->fetchColumn();
        if ($role === 'student') {
            $stmt = $this->conn->prepare(
                "SELECT c.id AS curso_id, c.titulo AS curso, u.id AS usuario_id,
                        u.nombre AS participante, u.foto AS avatar,
                        (SELECT m.mensaje FROM mensajes m
                         WHERE m.curso_id = c.id
                           AND ((m.remitente_id = :alumno_ultimo AND m.destinatario_id = u.id)
                             OR (m.remitente_id = u.id AND m.destinatario_id = :alumno_ultimo_2))
                         ORDER BY m.fecha_envio DESC, m.id DESC LIMIT 1) AS ultimo_mensaje,
                        (SELECT m.fecha_envio FROM mensajes m
                         WHERE m.curso_id = c.id
                           AND ((m.remitente_id = :alumno_fecha AND m.destinatario_id = u.id)
                             OR (m.remitente_id = u.id AND m.destinatario_id = :alumno_fecha_2))
                         ORDER BY m.fecha_envio DESC, m.id DESC LIMIT 1) AS fecha_ultimo_mensaje,
                        (SELECT COUNT(*) FROM mensajes m
                         WHERE m.curso_id = c.id AND m.remitente_id = u.id
                           AND m.destinatario_id = :alumno_no_leido AND m.leido = 0) AS no_leidos
                 FROM inscripciones i
                 INNER JOIN cursos c ON c.id = i.curso_id
                 INNER JOIN usuarios u ON u.id = c.instructor_id AND u.activo = 1
                 WHERE i.estudiante_id = :alumno AND i.estado IN ('activa', 'completada')
                 ORDER BY fecha_ultimo_mensaje DESC, c.titulo"
            );
            $stmt->execute(array(
                ':alumno_ultimo' => $userId,
                ':alumno_ultimo_2' => $userId,
                ':alumno_fecha' => $userId,
                ':alumno_fecha_2' => $userId,
                ':alumno_no_leido' => $userId,
                ':alumno' => $userId
            ));
        } elseif ($role === 'teacher') {
            $stmt = $this->conn->prepare(
                "SELECT c.id AS curso_id, c.titulo AS curso, u.id AS usuario_id,
                        u.nombre AS participante, u.foto AS avatar,
                        (SELECT m.mensaje FROM mensajes m
                         WHERE m.curso_id = c.id
                           AND ((m.remitente_id = u.id AND m.destinatario_id = :instructor_ultimo)
                             OR (m.remitente_id = :instructor_ultimo_2 AND m.destinatario_id = u.id))
                         ORDER BY m.fecha_envio DESC, m.id DESC LIMIT 1) AS ultimo_mensaje,
                        (SELECT m.fecha_envio FROM mensajes m
                         WHERE m.curso_id = c.id
                           AND ((m.remitente_id = u.id AND m.destinatario_id = :instructor_fecha)
                             OR (m.remitente_id = :instructor_fecha_2 AND m.destinatario_id = u.id))
                         ORDER BY m.fecha_envio DESC, m.id DESC LIMIT 1) AS fecha_ultimo_mensaje,
                        (SELECT COUNT(*) FROM mensajes m
                         WHERE m.curso_id = c.id AND m.remitente_id = u.id
                           AND m.destinatario_id = :instructor_no_leido AND m.leido = 0) AS no_leidos
                 FROM cursos c
                 INNER JOIN inscripciones i ON i.curso_id = c.id
                   AND i.estado IN ('activa', 'completada')
                 INNER JOIN usuarios u ON u.id = i.estudiante_id AND u.activo = 1
                 WHERE c.instructor_id = :instructor
                 ORDER BY fecha_ultimo_mensaje DESC, c.titulo, u.nombre"
            );
            $stmt->execute(array(
                ':instructor_ultimo' => $userId,
                ':instructor_ultimo_2' => $userId,
                ':instructor_fecha' => $userId,
                ':instructor_fecha_2' => $userId,
                ':instructor_no_leido' => $userId,
                ':instructor' => $userId
            ));
        } else {
            throw new InvalidArgumentException('El usuario no tiene un rol habilitado para la bandeja de mensajes.');
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function enviar($userId, $otherUserId, $courseId, $message) {
        if (!is_string($message)) {
            throw new InvalidArgumentException('El mensaje debe ser texto.');
        }
        $message = trim($message);
        if ($message === '' || strlen($message) > 5000) {
            throw new InvalidArgumentException('El mensaje debe tener entre 1 y 5000 caracteres.');
        }
        $this->validarRelacion($userId, $otherUserId, $courseId);

        $stmt = $this->conn->prepare(
            "INSERT INTO mensajes (remitente_id, destinatario_id, curso_id, mensaje)
             VALUES (:remitente, :destinatario, :curso, :mensaje)"
        );
        $stmt->execute(array(
            ':remitente' => $userId,
            ':destinatario' => $otherUserId,
            ':curso' => $courseId,
            ':mensaje' => $message
        ));
        return (int)$this->conn->lastInsertId();
    }

    private function validarRelacion($userId, $otherUserId, $courseId) {
        if ($userId === $otherUserId) {
            throw new InvalidArgumentException('No puedes enviarte mensajes a ti mismo.');
        }
        $stmt = $this->conn->prepare(
            "SELECT id, titulo, instructor_id
             FROM cursos WHERE id = :curso LIMIT 1"
        );
        $stmt->execute(array(':curso' => $courseId));
        $course = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$course) {
            throw new InvalidArgumentException('No se encontró el curso asociado.');
        }

        $instructorId = (int)$course['instructor_id'];
        $studentId = $instructorId === (int)$userId ? $otherUserId
            : ($instructorId === (int)$otherUserId ? $userId : null);
        if ($studentId === null) {
            throw new InvalidArgumentException('La conversación debe ser entre el instructor y un alumno del curso.');
        }
        $enrollment = $this->conn->prepare(
            "SELECT i.id
             FROM inscripciones i
             INNER JOIN usuarios u ON u.id = i.estudiante_id
             WHERE i.curso_id = :curso AND i.estudiante_id = :alumno
               AND i.estado IN ('activa', 'completada') AND u.activo = 1
             LIMIT 1"
        );
        $enrollment->execute(array(':curso' => $courseId, ':alumno' => $studentId));
        if (!$enrollment->fetchColumn()) {
            throw new InvalidArgumentException('Solo pueden conversar el instructor y alumnos inscritos en este curso.');
        }
        return $course;
    }
}
