<?php

interface UserRepositoryInterface {
    public function registrar($nombre, $email, $password, $rol, $genero = null, $fechaNacimiento = null, $foto = null);
    public function autenticar($email, $password);
    public function obtenerTodos();
    public function obtenerPerfil($id);
    public function actualizarPerfil($id, $datos);
    public function obtenerReporte($tipo);
    public function puedeAcceder($id, $rol);
    public function bloquear($id);
    public function desbloquear($id);
}

interface CourseRepositoryInterface {
    public function obtenerTodos($filters = array());
    public function obtenerPublico($id);
    public function obtenerParaCompra($id);
    public function obtener($id, $includeContents = false);
    public function obtenerInstructor($instructorId);
    public function crear($datos, $instructorId);
    public function actualizar($id, $datos, $instructorId);
    public function agregarNivel($cursoId, $datos, $instructorId);
    public function actualizarNivel($id, $datos, $instructorId);
    public function desactivar($id, $instructorId);
    public function desactivarNivel($id, $instructorId);
}

interface CategoryRepositoryInterface {
    public function obtenerTodas($includeInactive = false);
    public function guardar($datos, $adminId, $id = null);
    public function eliminar($id);
}

interface LearningRepositoryInterface {
    public function cotizar($userId, $cursoId, $nivelId = null);
    public function comprar($userId, $cursoId, $nivelId, $formaPago, $intentId = null, $expectedAmount = null);
    public function obtenerCompraPendiente($userId, $cursoId, $nivelId);
    public function marcarPagoFallido($paymentId);
    public function obtenerCompraStripe($userId, $intentId);
    public function confirmarStripe($paymentId);
    public function listarTransferenciasPendientes();
    public function confirmarTransferencia($paymentId);
    public function obtenerVentasInstructor($instructorId);
    public function obtenerKardex($userId, $filters);
    public function obtenerReporteVentasInstructor($instructorId, $filters);
    public function obtenerMisCursos($userId);
    public function obtenerCursoInscrito($userId, $courseId);
    public function obtenerNivelInscrito($userId, $courseId, $levelId);
    public function guardarAvance($userId, $courseId, $levelId, $percentage);
    public function obtenerCertificado($userId, $certificateId);
}

interface CommentRepositoryInterface {
    public function obtenerPorCurso($courseId);
    public function guardar($userId, $courseId, $comment, $rating);
    public function puedeComentar($userId, $courseId);
    public function listarAdmin();
    public function eliminar($commentId, $adminId, $cause);
}

interface MessageRepositoryInterface {
    public function obtenerConversacion($userId, $otherUserId, $courseId);
    public function obtenerBandeja($userId);
    public function enviar($userId, $otherUserId, $courseId, $message);
}

class User implements UserRepositoryInterface {
    private $conn;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function registrar($nombre, $email, $password, $rol, $genero = null, $fechaNacimiento = null, $foto = null) {
        if (!is_string($nombre) || !is_string($email) || !is_string($password) || !is_string($rol)) {
            throw new InvalidArgumentException("Los datos del registro no tienen un formato válido.");
        }

        $nombre = trim($nombre);
        $email = trim($email);

        if ($nombre === '' || strlen($nombre) > 150) {
            throw new InvalidArgumentException("El nombre es obligatorio y no debe exceder 150 caracteres.");
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 180) {
            throw new InvalidArgumentException("El correo electrónico no es válido.");
        }
        if (!$this->contrasenaValida($password)) {
            throw new InvalidArgumentException("La contraseña debe tener al menos 8 caracteres, una mayúscula, un número y un carácter especial.");
        }
        if (!in_array($rol, array('student', 'teacher'), true)) {
            throw new InvalidArgumentException("El rol solicitado no está permitido para el registro público.");
        }
        $genero = $this->validarGenero($genero);
        $fechaNacimiento = $this->validarFechaNacimiento($fechaNacimiento);
        $foto = $this->validarFoto($foto);

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new RuntimeException("No se pudo proteger la contraseña.");
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO usuarios
             (nombre, email, password, rol, genero, fecha_nacimiento, foto, activo, bloqueado, intentos_fallidos)
             VALUES (:nombre, :email, :password, :rol, :genero, :fecha_nacimiento, :foto, 1, 0, 0)"
        );
        $stmt->execute(array(
            ':nombre' => $nombre,
            ':email' => $email,
            ':password' => $hash,
            ':rol' => $rol,
            ':genero' => $genero,
            ':fecha_nacimiento' => $fechaNacimiento,
            ':foto' => $foto
        ));

        return (int)$this->conn->lastInsertId();
    }

    public function autenticar($email, $password) {
        $stmt = $this->conn->prepare(
            "SELECT id, nombre, email, password, rol, activo, bloqueado, intentos_fallidos
             FROM usuarios WHERE email = :email LIMIT 1"
        );
        $stmt->execute(array(':email' => trim($email)));
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario) {
            return array('status' => 401, 'error' => 'Correo o contraseña incorrectos.');
        }

        if ((int)$usuario['bloqueado'] === 1 || (int)$usuario['activo'] === 0) {
            return array('status' => 403, 'error' => 'La cuenta está bloqueada o inactiva. Contacte al administrador.');
        }

        if (!password_verify($password, $usuario['password'])) {
            $update = $this->conn->prepare(
                "UPDATE usuarios
                 SET bloqueado = IF(intentos_fallidos + 1 >= 3, 1, bloqueado),
                     intentos_fallidos = LEAST(intentos_fallidos + 1, 3)
                 WHERE id = :id"
            );
            $update->execute(array(':id' => $usuario['id']));

            $check = $this->conn->prepare(
                "SELECT intentos_fallidos, bloqueado FROM usuarios WHERE id = :id"
            );
            $check->execute(array(':id' => $usuario['id']));
            $estado = $check->fetch(PDO::FETCH_ASSOC);

            if ((int)$estado['bloqueado'] === 1) {
                return array('status' => 403, 'error' => 'Contraseña incorrecta. La cuenta fue bloqueada tras 3 intentos fallidos.');
            }

            $restantes = 3 - (int)$estado['intentos_fallidos'];
            return array(
                'status' => 401,
                'error' => 'Correo o contraseña incorrectos. Intentos restantes: ' . $restantes . '.'
            );
        }

        $reset = $this->conn->prepare(
            "UPDATE usuarios SET intentos_fallidos = 0 WHERE id = :id"
        );
        $reset->execute(array(':id' => $usuario['id']));
        unset($usuario['password'], $usuario['intentos_fallidos'], $usuario['activo'], $usuario['bloqueado']);

        return array('status' => 200, 'user' => $usuario);
    }

    public function obtenerTodos() {
        $stmt = $this->conn->query(
            "SELECT id, nombre, email, rol, activo, bloqueado, intentos_fallidos, fecha_ingreso
             FROM usuarios ORDER BY fecha_ingreso DESC"
        );
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPerfil($id) {
        $stmt = $this->conn->prepare(
            "SELECT id, nombre, email, rol, genero, fecha_nacimiento, foto,
                    fecha_ingreso, fecha_actualizacion
             FROM usuarios WHERE id = :id LIMIT 1"
        );
        $stmt->execute(array(':id' => $id));
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function actualizarPerfil($id, $datos) {
        if (!is_array($datos)) {
            throw new InvalidArgumentException('Los datos del perfil no son válidos.');
        }
        if (array_key_exists('rol', $datos) || array_key_exists('id', $datos)) {
            throw new InvalidArgumentException('No se permite cambiar el identificador ni el rol.');
        }

        $updates = array();
        $params = array(':id' => $id);
        if (array_key_exists('nombre', $datos)) {
            if (!is_string($datos['nombre']) || trim($datos['nombre']) === '' || strlen(trim($datos['nombre'])) > 150) {
                throw new InvalidArgumentException('El nombre es obligatorio y no debe exceder 150 caracteres.');
            }
            $updates[] = 'nombre = :nombre';
            $params[':nombre'] = trim($datos['nombre']);
        }
        if (array_key_exists('genero', $datos)) {
            $updates[] = 'genero = :genero';
            $params[':genero'] = $this->validarGenero($datos['genero']);
        }
        if (array_key_exists('fecha_nacimiento', $datos)) {
            $updates[] = 'fecha_nacimiento = :fecha_nacimiento';
            $params[':fecha_nacimiento'] = $this->validarFechaNacimiento($datos['fecha_nacimiento']);
        }
        if (array_key_exists('foto', $datos)) {
            $updates[] = 'foto = :foto';
            $params[':foto'] = $this->validarFoto($datos['foto']);
        }
        if (array_key_exists('email', $datos)) {
            if (!is_string($datos['email']) || !filter_var(trim($datos['email']), FILTER_VALIDATE_EMAIL)
                || strlen(trim($datos['email'])) > 180) {
                throw new InvalidArgumentException('El correo electrónico no es válido.');
            }
            $updates[] = 'email = :email';
            $params[':email'] = trim($datos['email']);
        }
        if (array_key_exists('password', $datos) && $datos['password'] !== '') {
            if (!$this->contrasenaValida($datos['password'])) {
                throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres, una mayúscula, un número y un carácter especial.');
            }
            $hash = password_hash($datos['password'], PASSWORD_DEFAULT);
            if ($hash === false) {
                throw new RuntimeException('No se pudo proteger la contraseña.');
            }
            $updates[] = 'password = :password';
            $params[':password'] = $hash;
        }
        if (!$updates) {
            throw new InvalidArgumentException('Indica al menos un dato para actualizar.');
        }
        $updates[] = 'fecha_actualizacion = CURRENT_TIMESTAMP';
        $stmt = $this->conn->prepare(
            'UPDATE usuarios SET ' . implode(', ', $updates) . ' WHERE id = :id'
        );
        $stmt->execute($params);
        return $this->obtenerPerfil($id);
    }

    private function validarGenero($genero) {
        if ($genero === null || $genero === '') return null;
        $validos = array('Masculino', 'Femenino', 'Otro', 'Prefiero no decir');
        if (!is_string($genero) || !in_array($genero, $validos, true)) {
            throw new InvalidArgumentException('El género seleccionado no es válido.');
        }
        return $genero;
    }

    private function validarFechaNacimiento($fecha) {
        if ($fecha === null || $fecha === '') return null;
        if (!is_string($fecha)) {
            throw new InvalidArgumentException('La fecha de nacimiento debe tener formato AAAA-MM-DD.');
        }
        $date = DateTime::createFromFormat('!Y-m-d', $fecha);
        $errors = DateTime::getLastErrors();
        if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count']))
            || $date->format('Y-m-d') !== $fecha || $date > new DateTime('today')) {
            throw new InvalidArgumentException('La fecha de nacimiento no es válida o está en el futuro.');
        }
        return $fecha;
    }

    private function validarFoto($foto) {
        if ($foto === null) return '/Cursotopia/img/logo.png';
        if (!is_string($foto)) {
            throw new InvalidArgumentException('La foto debe ser una URL o ruta válida.');
        }
        $foto = trim($foto);
        if ($foto === '') return '/Cursotopia/img/logo.png';
        if (strlen($foto) > 255) {
            throw new InvalidArgumentException('La foto debe ser una URL o ruta válida.');
        }
        $validUrl = filter_var($foto, FILTER_VALIDATE_URL) && preg_match('/^https?:\/\//i', $foto);
        $validPath = preg_match('~^/?[A-Za-z0-9._/-]+$~', $foto) && strpos($foto, '..') === false;
        if (!$validUrl && !$validPath) {
            throw new InvalidArgumentException('La foto debe ser una URL http(s) o una ruta relativa válida.');
        }
        return $foto;
    }

    public function puedeAcceder($id, $rol) {
        $stmt = $this->conn->prepare(
            "SELECT rol, activo, bloqueado FROM usuarios WHERE id = :id LIMIT 1"
        );
        $stmt->execute(array(':id' => $id));
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);
        return $usuario
            && $usuario['rol'] === $rol
            && (int)$usuario['activo'] === 1
            && (int)$usuario['bloqueado'] === 0;
    }

    public function obtenerReporte($type) {
        if ($type === 'teacher') {
            $stmt = $this->conn->query(
                "SELECT u.id, u.email AS usuario, u.nombre, u.fecha_ingreso,
                        COUNT(DISTINCT c.id) AS cantidad_cursos,
                        COALESCE(SUM(CASE
                            WHEN p.estado = 'confirmado' AND p.monto > 0 THEN p.monto
                            ELSE 0 END), 0) AS ganancias
                 FROM usuarios u
                 LEFT JOIN cursos c ON c.instructor_id = u.id
                 LEFT JOIN pagos p ON p.curso_id = c.id
                 WHERE u.rol = 'teacher' AND u.activo = 1 AND u.bloqueado = 0
                 GROUP BY u.id, u.email, u.nombre, u.fecha_ingreso
                 ORDER BY u.nombre"
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        if ($type === 'student') {
            $stmt = $this->conn->query(
                "SELECT u.id, u.email AS usuario, u.nombre, u.fecha_ingreso,
                        COUNT(DISTINCT i.id) AS cursos_inscritos,
                        COUNT(DISTINCT CASE WHEN i.estado = 'completada' THEN i.id END) AS cursos_terminados,
                        CASE WHEN COUNT(DISTINCT i.id) = 0 THEN 0
                             ELSE ROUND(
                               COUNT(DISTINCT CASE WHEN i.estado = 'completada' THEN i.id END) * 100.0
                               / COUNT(DISTINCT i.id), 2
                             ) END AS porcentaje_terminados
                 FROM usuarios u
                 LEFT JOIN inscripciones i
                   ON i.estudiante_id = u.id AND i.estado IN ('activa', 'completada')
                 WHERE u.rol = 'student' AND u.activo = 1 AND u.bloqueado = 0
                 GROUP BY u.id, u.email, u.nombre, u.fecha_ingreso
                 ORDER BY u.nombre"
            );
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        throw new InvalidArgumentException('El tipo de usuario debe ser instructor o estudiante.');
    }

    public function bloquear($id) {
        $stmt = $this->conn->prepare(
            "UPDATE usuarios SET bloqueado = 1
             WHERE id = :id AND activo = 1 AND bloqueado = 0"
        );
        $stmt->execute(array(':id' => $id));

        if ($stmt->rowCount() > 0) {
            return 'bloqueado';
        }

        $check = $this->conn->prepare(
            "SELECT activo, bloqueado FROM usuarios WHERE id = :id"
        );
        $check->execute(array(':id' => $id));
        $usuario = $check->fetch(PDO::FETCH_ASSOC);
        if (!$usuario) {
            return 'no_encontrado';
        }
        if ((int)$usuario['bloqueado'] === 1) {
            return 'ya_bloqueado';
        }
        if ((int)$usuario['activo'] === 0) {
            return 'inactivo';
        }
        return 'conflicto';
    }

    public function desbloquear($id) {
        $stmt = $this->conn->prepare(
            "UPDATE usuarios
             SET bloqueado = 0, intentos_fallidos = 0
             WHERE id = :id AND bloqueado = 1"
        );
        $stmt->execute(array(':id' => $id));

        if ($stmt->rowCount() > 0) {
            $check = $this->conn->prepare("SELECT activo FROM usuarios WHERE id = :id");
            $check->execute(array(':id' => $id));
            return (int)$check->fetchColumn() === 1
                ? 'desbloqueado'
                : 'desbloqueado_inactivo';
        }

        $check = $this->conn->prepare(
            "SELECT bloqueado FROM usuarios WHERE id = :id"
        );
        $check->execute(array(':id' => $id));
        $bloqueado = $check->fetchColumn();
        if ($bloqueado === false) {
            return 'no_encontrado';
        }
        return (int)$bloqueado === 1 ? 'conflicto' : 'no_bloqueado';
    }

    private function contrasenaValida($password) {
        return is_string($password)
            && strlen($password) >= 8
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[0-9]/', $password)
            && preg_match('/[^A-Za-z0-9]/', $password);
    }
}

class CourseModel implements CourseRepositoryInterface {
    private $conn;

    public function __construct(PDO $db) {
        $this->conn = $db;
    }

    public function obtenerTodos($filters = array()) {
        $where = array('c.activo = 1', 'cat.activo = 1', 'c.fecha_publicacion IS NOT NULL');
        $params = array();

        if (!empty($filters['categoria_id'])) {
            $categoryId = filter_var($filters['categoria_id'], FILTER_VALIDATE_INT);
            if ($categoryId === false || $categoryId < 1) {
                throw new InvalidArgumentException('El filtro de categoría no es válido.');
            }
            $where[] = 'c.categoria_id = :categoria_id';
            $params[':categoria_id'] = $categoryId;
        }
        if (!empty($filters['q'])) {
            if (!is_string($filters['q'])) {
                throw new InvalidArgumentException('El texto de búsqueda no es válido.');
            }
            $where[] = 'c.titulo LIKE :query_title';
            $query = '%' . trim($filters['q']) . '%';
            $params[':query_title'] = $query;
        }
        if (isset($filters['instructor']) && $filters['instructor'] !== '') {
            if (!is_string($filters['instructor'])) {
                throw new InvalidArgumentException('El filtro de instructor no es válido.');
            }
            $where[] = 'u.nombre LIKE :instructor_filter';
            $params[':instructor_filter'] = '%' . trim($filters['instructor']) . '%';
        }
        if (!empty($filters['desde'])) {
            if (!is_string($filters['desde']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['desde'])) {
                throw new InvalidArgumentException('La fecha inicial debe tener formato AAAA-MM-DD.');
            }
            $where[] = 'c.fecha_publicacion >= :desde';
            $params[':desde'] = $filters['desde'] . ' 00:00:00';
        }
        if (!empty($filters['hasta'])) {
            if (!is_string($filters['hasta']) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['hasta'])) {
                throw new InvalidArgumentException('La fecha final debe tener formato AAAA-MM-DD.');
            }
            $where[] = 'c.fecha_publicacion < DATE_ADD(:hasta, INTERVAL 1 DAY)';
            $params[':hasta'] = $filters['hasta'];
        }

        $orden = isset($filters['orden']) ? $filters['orden'] : 'recientes';
        $ordenes = array(
            'recientes' => 'c.fecha_publicacion DESC, c.id DESC',
            'mejor_calificados' => 'calificacion_promedio DESC, cantidad_comentarios DESC, c.id DESC',
            'mas_vendidos' => 'ventas_confirmadas DESC, c.fecha_publicacion DESC, c.id DESC'
        );
        if (!isset($ordenes[$orden])) {
            throw new InvalidArgumentException('El orden de cursos solicitado no es válido.');
        }

        $stmt = $this->conn->prepare(
            "SELECT c.id, c.titulo, c.costo, c.modalidad_precio, c.imagen, c.descripcion,
                    c.fecha_publicacion, u.nombre AS instructor,
                    cat.id AS categoria_id, cat.nombre AS categoria,
                    (SELECT COUNT(*) FROM niveles n WHERE n.curso_id = c.id AND n.activo = 1) AS cantidad_niveles,
                    (SELECT MIN(n2.costo) FROM niveles n2 WHERE n2.curso_id = c.id AND n2.activo = 1) AS precio_minimo_nivel,
                    (SELECT AVG(cm.calificacion) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS calificacion_promedio,
                    (SELECT COUNT(*) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS cantidad_comentarios,
                    (SELECT COUNT(DISTINCT i.id)
                     FROM inscripciones i
                     LEFT JOIN pagos p ON p.inscripcion_id = i.id AND p.estado = 'confirmado'
                     WHERE i.curso_id = c.id AND i.estado IN ('activa', 'completada')
                       AND (p.id IS NOT NULL OR c.costo = 0)) AS ventas_confirmadas
             FROM cursos c
             INNER JOIN usuarios u ON u.id = c.instructor_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY " . $ordenes[$orden]
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPublico($id) {
        $stmt = $this->conn->prepare(
            "SELECT c.id, c.titulo, c.descripcion, c.imagen, c.costo, c.modalidad_precio,
                    c.fecha_publicacion, u.nombre AS instructor,
                    cat.nombre AS categoria,
                    (SELECT AVG(cm.calificacion) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS calificacion_promedio,
                    (SELECT COUNT(*) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS cantidad_comentarios
             FROM cursos c
             INNER JOIN usuarios u ON u.id = c.instructor_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             WHERE c.id = :id AND c.activo = 1 AND cat.activo = 1 LIMIT 1"
        );
        $stmt->execute(array(':id' => $id));
        $course = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$course) return null;
        $levels = $this->conn->prepare(
            "SELECT titulo FROM niveles
             WHERE curso_id = :curso AND activo = 1 ORDER BY numero_orden"
        );
        $levels->execute(array(':curso' => $id));
        $course['niveles'] = $levels->fetchAll(PDO::FETCH_ASSOC);
        return $course;
    }

    public function obtenerParaCompra($id) {
        $stmt = $this->conn->prepare(
            "SELECT c.id, c.titulo, c.descripcion, c.imagen, c.costo, c.modalidad_precio,
                    c.fecha_publicacion, c.instructor_id, u.nombre AS instructor,
                    cat.nombre AS categoria,
                    (SELECT AVG(cm.calificacion) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS calificacion_promedio,
                    (SELECT COUNT(*) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS cantidad_comentarios,
                    (SELECT MIN(n2.costo) FROM niveles n2
                     WHERE n2.curso_id = c.id AND n2.activo = 1) AS precio_minimo_nivel
             FROM cursos c
             INNER JOIN usuarios u ON u.id = c.instructor_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             WHERE c.id = :id AND c.activo = 1 AND cat.activo = 1 LIMIT 1"
        );
        $stmt->execute(array(':id' => $id));
        $course = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$course) return null;
        $levels = $this->conn->prepare(
            "SELECT id, titulo, descripcion, numero_orden, costo, activo FROM niveles
             WHERE curso_id = :curso AND activo = 1 ORDER BY numero_orden"
        );
        $levels->execute(array(':curso' => $id));
        $course['niveles'] = $levels->fetchAll(PDO::FETCH_ASSOC);
        return $course;
    }

    public function obtener($id, $includeContents = false) {
        $stmt = $this->conn->prepare(
            "SELECT c.*, u.nombre AS instructor, cat.nombre AS categoria,
                    (SELECT AVG(cm.calificacion) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS calificacion_promedio,
                    (SELECT COUNT(*) FROM comentarios cm
                     WHERE cm.curso_id = c.id AND cm.eliminado = 0) AS cantidad_comentarios
             FROM cursos c
             INNER JOIN usuarios u ON u.id = c.instructor_id
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             WHERE c.id = :id AND c.activo = 1 AND cat.activo = 1
             LIMIT 1"
        );
        $stmt->execute(array(':id' => $id));
        $course = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$course) {
            return null;
        }

        $course['niveles'] = $this->obtenerNiveles((int)$course['id'], $includeContents);
        return $course;
    }

    public function obtenerInstructor($instructorId) {
        $stmt = $this->conn->prepare(
            "SELECT c.id, c.titulo, c.descripcion, c.imagen, c.costo,
                    c.modalidad_precio, c.categoria_id, c.activo,
                    c.fecha_publicacion, cat.nombre AS categoria,
                    (SELECT COUNT(*) FROM niveles n WHERE n.curso_id = c.id AND n.activo = 1) AS cantidad_niveles
             FROM cursos c
             INNER JOIN categorias cat ON cat.id = c.categoria_id
             WHERE c.instructor_id = :instructor_id
             ORDER BY c.fecha_creacion DESC"
        );
        $stmt->execute(array(':instructor_id' => $instructorId));
        $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($courses as &$course) {
            $levels = $this->conn->prepare(
                "SELECT id, titulo, descripcion, numero_orden, costo, activo
                 FROM niveles WHERE curso_id = :curso ORDER BY numero_orden"
            );
            $levels->execute(array(':curso' => $course['id']));
            $course['niveles'] = $levels->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($course);
        return $courses;
    }

    public function crear($datos, $instructorId) {
        $datos = $this->validarCurso($datos);
        $niveles = isset($datos['niveles']) && is_array($datos['niveles']) ? $datos['niveles'] : array();
        if (!$niveles) {
            throw new InvalidArgumentException('El curso debe incluir al menos un nivel.');
        }
        foreach ($niveles as $nivel) {
            $this->validarNivel($nivel);
        }

        $this->conn->beginTransaction();
        try {
            $this->verificarCategoria($datos['categoria_id']);
            $stmt = $this->conn->prepare(
                "INSERT INTO cursos
                 (titulo, imagen, descripcion, costo, modalidad_precio, categoria_id,
                  instructor_id, creado_por, activo, fecha_publicacion)
                 VALUES (:titulo, :imagen, :descripcion, :costo, :modalidad, :categoria,
                         :instructor, :creador, 0, NULL)"
            );
            $stmt->execute(array(
                ':titulo' => $datos['titulo'],
                ':imagen' => $datos['imagen'],
                ':descripcion' => $datos['descripcion'],
                ':costo' => $datos['costo'],
                ':modalidad' => $datos['modalidad_precio'],
                ':categoria' => $datos['categoria_id'],
                ':instructor' => $instructorId,
                ':creador' => $instructorId
            ));
            $courseId = (int)$this->conn->lastInsertId();

            $position = 1;
            foreach ($niveles as $nivel) {
                $this->insertarNivel($courseId, $nivel, $position++);
            }

            $this->conn->prepare("UPDATE niveles SET activo = 1 WHERE curso_id = :curso")
                ->execute(array(':curso' => $courseId));
            $this->conn->prepare(
                "UPDATE cursos SET activo = 1, fecha_publicacion = CURRENT_TIMESTAMP WHERE id = :id"
            )->execute(array(':id' => $courseId));
            $this->conn->commit();
            return $courseId;
        } catch (Throwable $exception) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $exception;
        }
    }

    public function actualizar($id, $datos, $instructorId) {
        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare(
                "SELECT * FROM cursos
                 WHERE id = :id AND instructor_id = :instructor AND activo = 1
                 LIMIT 1 FOR UPDATE"
            );
            $stmt->execute(array(':id' => $id, ':instructor' => $instructorId));
            $current = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$current) {
                $this->conn->rollBack();
                return false;
            }

            $merged = array_merge($current, is_array($datos) ? $datos : array());
            $valid = $this->validarCurso($merged);
            $this->verificarCategoria($valid['categoria_id']);
            $enrollments = $this->conn->prepare(
                "SELECT COUNT(*) FROM inscripciones WHERE curso_id = :curso"
            );
            $enrollments->execute(array(':curso' => $id));
            if ((int)$enrollments->fetchColumn() > 0
                && ((string)$valid['modalidad_precio'] !== (string)$current['modalidad_precio']
                    || number_format((float)$valid['costo'], 2, '.', '')
                        !== number_format((float)$current['costo'], 2, '.', ''))) {
                throw new InvalidArgumentException('No se puede cambiar el precio o modalidad cuando ya hay inscripciones.');
            }

            $update = $this->conn->prepare(
                "UPDATE cursos
                 SET titulo = :titulo, imagen = :imagen, descripcion = :descripcion,
                     costo = :costo, modalidad_precio = :modalidad, categoria_id = :categoria
                 WHERE id = :id AND instructor_id = :instructor AND activo = 1"
            );
            $update->execute(array(
                ':titulo' => $valid['titulo'],
                ':imagen' => $valid['imagen'],
                ':descripcion' => $valid['descripcion'],
                ':costo' => $valid['costo'],
                ':modalidad' => $valid['modalidad_precio'],
                ':categoria' => $valid['categoria_id'],
                ':id' => $id,
                ':instructor' => $instructorId
            ));
            $this->conn->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $exception;
        }
    }

    public function agregarNivel($cursoId, $datos, $instructorId) {
        $this->validarNivel($datos);
        $this->conn->beginTransaction();
        try {
            $course = $this->conn->prepare(
                "SELECT id FROM cursos
                 WHERE id = :curso AND instructor_id = :instructor AND activo = 1
                 LIMIT 1 FOR UPDATE"
            );
            $course->execute(array(':curso' => $cursoId, ':instructor' => $instructorId));
            if (!$course->fetchColumn()) {
                $this->conn->rollBack();
                return false;
            }
            $enrollments = $this->conn->prepare(
                "SELECT COUNT(*) FROM inscripciones WHERE curso_id = :curso"
            );
            $enrollments->execute(array(':curso' => $cursoId));
            if ((int)$enrollments->fetchColumn() > 0) {
                throw new InvalidArgumentException('No se pueden agregar niveles cuando el curso ya tiene inscripciones.');
            }
            $stmt = $this->conn->prepare(
                "SELECT COALESCE(MAX(numero_orden), 0) + 1
                 FROM niveles WHERE curso_id = :curso"
            );
            $stmt->execute(array(':curso' => $cursoId));
            $order = (int)$stmt->fetchColumn();
            $id = $this->insertarNivel($cursoId, $datos, $order);
            $this->conn->prepare("UPDATE niveles SET activo = 1 WHERE id = :id")
                ->execute(array(':id' => $id));
            $this->conn->commit();
            return $id;
        } catch (Throwable $exception) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $exception;
        }
    }

    public function actualizarNivel($id, $datos, $instructorId) {
        $level = $this->obtenerNivelPropietario($id, $instructorId);
        if (!$level) {
            return false;
        }
        if (!is_array($datos)) {
            throw new InvalidArgumentException('Los datos del nivel no son válidos.');
        }

        $merged = array_merge($level, $datos);
        if (!array_key_exists('contenidos', $datos)) {
            $merged['contenidos'] = $this->obtenerContenidos((int)$id);
        }
        $this->validarNivel($merged);

        $this->conn->beginTransaction();
        try {
            $stmt = $this->conn->prepare(
                "UPDATE niveles
                 SET titulo = :titulo, descripcion = :descripcion, costo = :costo
                 WHERE id = :id"
            );
            $stmt->execute(array(
                ':titulo' => $merged['titulo'],
                ':descripcion' => $merged['descripcion'],
                ':costo' => $this->precio($merged['costo'], 'costo del nivel'),
                ':id' => $id
            ));
            if (array_key_exists('contenidos', $datos)) {
                $this->conn->prepare("DELETE FROM nivel_contenidos WHERE nivel_id = :id")
                    ->execute(array(':id' => $id));
                $this->insertarContenidos((int)$id, $merged['contenidos']);
            }
            $this->conn->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $exception;
        }
    }

    public function desactivar($id, $instructorId) {
        $stmt = $this->conn->prepare(
            "UPDATE cursos SET activo = 0
             WHERE id = :id AND instructor_id = :instructor AND activo = 1"
        );
        $stmt->execute(array(':id' => $id, ':instructor' => $instructorId));
        return $stmt->rowCount() > 0;
    }

    public function desactivarNivel($id, $instructorId) {
        $level = $this->obtenerNivelPropietario($id, $instructorId);
        if (!$level) {
            return false;
        }
        $this->conn->beginTransaction();
        try {
            $course = $this->conn->prepare(
                "SELECT id FROM cursos
                 WHERE id = :curso AND instructor_id = :instructor
                 LIMIT 1 FOR UPDATE"
            );
            $course->execute(array(':curso' => $level['curso_id'], ':instructor' => $instructorId));
            if (!$course->fetchColumn()) {
                $this->conn->rollBack();
                return false;
            }
            $enrollments = $this->conn->prepare(
                "SELECT COUNT(*) FROM inscripciones WHERE curso_id = :curso"
            );
            $enrollments->execute(array(':curso' => $level['curso_id']));
            if ((int)$enrollments->fetchColumn() > 0) {
                throw new InvalidArgumentException('No se pueden desactivar niveles cuando el curso ya tiene inscripciones.');
            }
            $count = $this->conn->prepare(
                "SELECT COUNT(*) FROM niveles WHERE curso_id = :curso AND activo = 1"
            );
            $count->execute(array(':curso' => $level['curso_id']));
            if ((int)$count->fetchColumn() <= 1) {
                throw new InvalidArgumentException('Un curso debe conservar al menos un nivel activo.');
            }

            $update = $this->conn->prepare(
                "UPDATE niveles SET activo = 0 WHERE id = :id AND activo = 1"
            );
            $update->execute(array(':id' => $id));
            $this->conn->commit();
            return $update->rowCount() > 0;
        } catch (Throwable $exception) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw $exception;
        }
    }

    private function validarCurso($datos) {
        if (!is_array($datos)) {
            throw new InvalidArgumentException('Los datos del curso no son válidos.');
        }
        $title = isset($datos['titulo']) && is_string($datos['titulo']) ? trim($datos['titulo']) : '';
        $description = isset($datos['descripcion']) && is_string($datos['descripcion'])
            ? trim($datos['descripcion']) : '';
        $image = isset($datos['imagen']) && is_string($datos['imagen']) ? trim($datos['imagen']) : '';
        $mode = isset($datos['modalidad_precio']) ? $datos['modalidad_precio'] : 'curso';
        $categoryId = isset($datos['categoria_id'])
            && (is_int($datos['categoria_id']) || is_string($datos['categoria_id']))
            ? filter_var((string)$datos['categoria_id'], FILTER_VALIDATE_INT)
            : false;

        if ($title === '' || strlen($title) > 180 || $description === '') {
            throw new InvalidArgumentException('El título y la descripción son obligatorios; el título no debe exceder 180 caracteres.');
        }
        if (isset($datos['imagen']) && $datos['imagen'] !== null && !is_string($datos['imagen'])) {
            throw new InvalidArgumentException('La imagen debe ser una URL o ruta de texto.');
        }
        if (strlen($image) > 255) {
            throw new InvalidArgumentException('La ruta de imagen no debe exceder 255 caracteres.');
        }
        if ($image !== '' && !$this->recursoValido($image)) {
            throw new InvalidArgumentException('La imagen debe ser una URL HTTP(S) o una ruta relativa válida.');
        }
        if ($categoryId === false || (int)$categoryId < 1) {
            throw new InvalidArgumentException('Selecciona una categoría válida.');
        }
        if (!in_array($mode, array('curso', 'nivel'), true)) {
            throw new InvalidArgumentException('La modalidad de precio debe ser curso o nivel.');
        }

        return array(
            'titulo' => $title,
            'descripcion' => $description,
            'imagen' => $image !== '' ? $image : null,
            'costo' => $this->precio(isset($datos['costo']) ? $datos['costo'] : null, 'costo'),
            'modalidad_precio' => $mode,
            'categoria_id' => (int)$categoryId,
            'niveles' => isset($datos['niveles']) ? $datos['niveles'] : array()
        );
    }

    private function validarNivel($datos) {
        if (!is_array($datos)) {
            throw new InvalidArgumentException('Los datos del nivel no son válidos.');
        }
        $title = isset($datos['titulo']) && is_string($datos['titulo']) ? trim($datos['titulo']) : '';
        if ($title === '' || strlen($title) > 180) {
            throw new InvalidArgumentException('Cada nivel necesita un título de hasta 180 caracteres.');
        }
        if (isset($datos['descripcion']) && !is_string($datos['descripcion'])) {
            throw new InvalidArgumentException('La descripción del nivel debe ser texto.');
        }
        $contents = isset($datos['contenidos']) && is_array($datos['contenidos'])
            ? $datos['contenidos'] : array();
        $videoCount = 0;

        foreach ($contents as $content) {
            if (!is_array($content) || !isset($content['tipo'])
                || !in_array($content['tipo'], array('texto', 'pdf', 'enlace', 'imagen', 'video'), true)) {
                throw new InvalidArgumentException('Cada contenido debe tener un tipo válido.');
            }
            foreach (array('titulo', 'contenido', 'archivo', 'url') as $field) {
                if (isset($content[$field]) && !is_string($content[$field])) {
                    throw new InvalidArgumentException('Los datos del contenido deben ser texto.');
                }
            }
            if ($content['tipo'] === 'texto' && empty($content['contenido'])) {
                throw new InvalidArgumentException('El contenido de tipo texto no puede estar vacío.');
            }
            if (in_array($content['tipo'], array('enlace', 'video'), true) && empty($content['url'])) {
                throw new InvalidArgumentException('Los enlaces y videos requieren una URL.');
            }
            if (in_array($content['tipo'], array('pdf', 'imagen'), true)
                && empty($content['archivo']) && empty($content['url'])) {
                throw new InvalidArgumentException('El PDF y la imagen requieren una ruta o URL.');
            }
            if (!empty($content['url']) && !$this->recursoValido($content['url'])) {
                throw new InvalidArgumentException('Las URL de contenido deben usar HTTP(S) o una ruta relativa.');
            }
            if (!empty($content['archivo']) && !$this->recursoValido($content['archivo'])) {
                throw new InvalidArgumentException('Las rutas de archivo deben usar HTTP(S) o una ruta relativa.');
            }
            if (isset($content['titulo']) && strlen($content['titulo']) > 180) {
                throw new InvalidArgumentException('El título del contenido no debe exceder 180 caracteres.');
            }
            if (isset($content['url']) && strlen($content['url']) > 500) {
                throw new InvalidArgumentException('La URL de contenido no debe exceder 500 caracteres.');
            }
            if (isset($content['archivo']) && strlen($content['archivo']) > 255) {
                throw new InvalidArgumentException('La ruta del archivo no debe exceder 255 caracteres.');
            }
            if ($content['tipo'] === 'video') {
                $videoCount++;
            }
        }
        if ($videoCount < 1) {
            throw new InvalidArgumentException('Cada nivel debe incluir al menos un video.');
        }

        return true;
    }

    private function precio($value, $label) {
        if (!is_numeric($value) || (float)$value < 0 || (float)$value > 9999999999.99) {
            throw new InvalidArgumentException('El ' . $label . ' debe ser un monto válido igual o mayor a cero.');
        }
        return number_format((float)$value, 2, '.', '');
    }

    private function recursoValido($value) {
        return is_string($value)
            && !preg_match('/[\r\n]/', $value)
            && preg_match('/^(https?:\/\/|\/|\.\/)/i', $value);
    }

    private function verificarCategoria($categoryId) {
        $stmt = $this->conn->prepare("SELECT id FROM categorias WHERE id = :id AND activo = 1");
        $stmt->execute(array(':id' => $categoryId));
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException('La categoría seleccionada no existe o está inactiva.');
        }
    }

    private function insertarNivel($courseId, $level, $order) {
        $stmt = $this->conn->prepare(
            "INSERT INTO niveles (curso_id, titulo, descripcion, numero_orden, costo, activo)
             VALUES (:curso, :titulo, :descripcion, :orden, :costo, 0)"
        );
        $stmt->execute(array(
            ':curso' => $courseId,
            ':titulo' => trim($level['titulo']),
            ':descripcion' => isset($level['descripcion']) ? $level['descripcion'] : null,
            ':orden' => $order,
            ':costo' => $this->precio(isset($level['costo']) ? $level['costo'] : 0, 'costo del nivel')
        ));
        $levelId = (int)$this->conn->lastInsertId();
        $this->insertarContenidos($levelId, $level['contenidos']);
        return $levelId;
    }

    private function insertarContenidos($levelId, $contents) {
        $stmt = $this->conn->prepare(
            "INSERT INTO nivel_contenidos
             (nivel_id, tipo, titulo, contenido, archivo, url, numero_orden, obligatorio)
             VALUES (:nivel, :tipo, :titulo, :contenido, :archivo, :url, :orden, :obligatorio)"
        );
        foreach (array_values($contents) as $index => $item) {
            $file = isset($item['archivo']) && $item['archivo'] !== ''
                ? $item['archivo']
                : (isset($item['url']) && in_array($item['tipo'], array('pdf', 'imagen'), true)
                    ? $item['url'] : null);
            $stmt->execute(array(
                ':nivel' => $levelId,
                ':tipo' => $item['tipo'],
                ':titulo' => isset($item['titulo']) ? $item['titulo'] : null,
                ':contenido' => isset($item['contenido']) ? $item['contenido'] : null,
                ':archivo' => $file,
                ':url' => isset($item['url']) && in_array($item['tipo'], array('enlace', 'video'), true)
                    ? $item['url'] : null,
                ':orden' => $index + 1,
                ':obligatorio' => !empty($item['obligatorio']) ? 1 : 0
            ));
        }
    }

    private function obtenerNiveles($courseId, $includeContents) {
        $stmt = $this->conn->prepare(
            "SELECT id, curso_id, titulo, descripcion, numero_orden, costo, activo
             FROM niveles WHERE curso_id = :curso AND activo = 1 ORDER BY numero_orden"
        );
        $stmt->execute(array(':curso' => $courseId));
        $levels = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($includeContents) {
            foreach ($levels as &$level) {
                $level['contenidos'] = $this->obtenerContenidos((int)$level['id']);
            }
            unset($level);
        }
        return $levels;
    }

    private function obtenerContenidos($levelId) {
        $stmt = $this->conn->prepare(
            "SELECT id, tipo, titulo, contenido, archivo, url, numero_orden, obligatorio
             FROM nivel_contenidos WHERE nivel_id = :nivel ORDER BY numero_orden, id"
        );
        $stmt->execute(array(':nivel' => $levelId));
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function obtenerCursoPropietario($id, $instructorId) {
        $stmt = $this->conn->prepare(
            "SELECT * FROM cursos WHERE id = :id AND instructor_id = :instructor LIMIT 1"
        );
        $stmt->execute(array(':id' => $id, ':instructor' => $instructorId));
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private function obtenerNivelPropietario($id, $instructorId) {
        $stmt = $this->conn->prepare(
            "SELECT n.*, c.instructor_id
             FROM niveles n INNER JOIN cursos c ON c.id = n.curso_id
             WHERE n.id = :id AND c.instructor_id = :instructor LIMIT 1"
        );
        $stmt->execute(array(':id' => $id, ':instructor' => $instructorId));
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
