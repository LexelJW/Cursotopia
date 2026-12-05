<?php

class ApiController {
    private $users;
    private $courses;
    private $categories;
    private $learning;
    private $comments;
    private $messages;
    private $stripe;
    private $auth;

    public function __construct(
        UserRepositoryInterface $users,
        CourseRepositoryInterface $courses,
        CategoryRepositoryInterface $categories,
        LearningRepositoryInterface $learning,
        CommentRepositoryInterface $comments,
        MessageRepositoryInterface $messages,
        StripePaymentGatewayInterface $stripe,
        AuthMiddleware $auth
    ) {
        $this->users = $users;
        $this->courses = $courses;
        $this->categories = $categories;
        $this->learning = $learning;
        $this->comments = $comments;
        $this->messages = $messages;
        $this->stripe = $stripe;
        $this->auth = $auth;
    }

    public function registrarUsuario() {
        $input = $this->leerJson();
        if ($input === null) {
            return $this->responder(400, array('error' => 'El cuerpo de la solicitud debe ser JSON válido.'));
        }

        try {
            $id = $this->users->registrar(
                isset($input['nombre']) ? $input['nombre'] : '',
                isset($input['email']) ? $input['email'] : '',
                isset($input['password']) ? $input['password'] : '',
                isset($input['rol']) ? $input['rol'] : 'student',
                isset($input['genero']) ? $input['genero'] : null,
                isset($input['fecha_nacimiento']) ? $input['fecha_nacimiento'] : null,
                isset($input['foto']) ? $input['foto'] : null
            );
            return $this->responder(201, array(
                'status' => 201,
                'mensaje' => 'Usuario registrado con éxito.',
                'id' => $id
            ));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return $this->responder(409, array('error' => 'El correo ya está registrado.'));
            }
            throw $exception;
        }
    }

    public function loginUsuario() {
        $input = $this->leerJson();
        if ($input === null || empty($input['email']) || !isset($input['password']) || $input['password'] === '') {
            return $this->responder(400, array('error' => 'Correo y contraseña son obligatorios.'));
        }
        if (!is_string($input['email']) || !is_string($input['password'])
            || !filter_var($input['email'], FILTER_VALIDATE_EMAIL)) {
            return $this->responder(400, array('error' => 'Las credenciales no tienen un formato válido.'));
        }

        $resultado = $this->users->autenticar($input['email'], $input['password']);
        if ($resultado['status'] !== 200) {
            return $this->responder($resultado['status'], array('error' => $resultado['error']));
        }

        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException('No se pudo iniciar la sesión.');
        }
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('No se pudo renovar el identificador de sesión.');
        }
        $usuario = $resultado['user'];
        $_SESSION['user_id'] = (int)$usuario['id'];
        $_SESSION['usuario'] = $usuario['email'];
        $_SESSION['rol'] = $usuario['rol'];

        return $this->responder(200, array(
            'status' => 200,
            'mensaje' => 'Login exitoso.',
            'usuario' => array(
                'id' => (int)$usuario['id'],
                'name' => $usuario['nombre'],
                'email' => $usuario['email'],
                'role' => $usuario['rol']
            )
        ));
    }

    public function obtenerPerfil() {
        $profile = $this->users->obtenerPerfil((int)$_SESSION['user_id']);
        if (!$profile) {
            return $this->responder(404, array('error' => 'No se encontró el perfil de usuario.'));
        }
        return $this->responder(200, $profile);
    }

    public function actualizarPerfil() {
        $input = $this->leerJson();
        if ($input === null) {
            return $this->responder(400, array('error' => 'El cuerpo de la solicitud debe ser JSON válido.'));
        }
        try {
            $profile = $this->users->actualizarPerfil((int)$_SESSION['user_id'], $input);
            if (!$profile) {
                return $this->responder(404, array('error' => 'No se encontró el perfil de usuario.'));
            }
            return $this->responder(200, array('mensaje' => 'Perfil actualizado correctamente.', 'perfil' => $profile));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return $this->responder(409, array('error' => 'El correo ya está registrado por otra cuenta.'));
            }
            throw $exception;
        }
    }

    public function subirArchivo() {
        if (!isset($_FILES['archivo']) || !is_array($_FILES['archivo'])) {
            return $this->responder(400, array('error' => 'Selecciona un archivo para subir.'));
        }
        $file = $_FILES['archivo'];
        if (!isset($file['error'], $file['tmp_name'], $file['name'], $file['size'])
            || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return $this->responder(400, array('error' => 'La carga del archivo no se completó correctamente.'));
        }

        $type = isset($_POST['tipo']) && is_string($_POST['tipo']) ? $_POST['tipo'] : '';
        $rules = array(
            'avatar' => array('folder' => 'avatars', 'extensions' => array('jpg', 'jpeg', 'png', 'webp'),
                'mimes' => array('image/jpeg', 'image/png', 'image/webp'), 'max' => 5 * 1024 * 1024),
            'curso' => array('folder' => 'cursos', 'extensions' => array('jpg', 'jpeg', 'png', 'webp'),
                'mimes' => array('image/jpeg', 'image/png', 'image/webp'), 'max' => 5 * 1024 * 1024),
            'nivel' => array('folder' => 'cursos', 'extensions' => array('jpg', 'jpeg', 'png', 'webp'),
                'mimes' => array('image/jpeg', 'image/png', 'image/webp'), 'max' => 5 * 1024 * 1024),
            'video' => array('folder' => 'videos', 'extensions' => array('mp4', 'webm'),
                'mimes' => array('video/mp4', 'video/webm'), 'max' => 100 * 1024 * 1024),
            'documento' => array('folder' => 'docs', 'extensions' => array('pdf'),
                'mimes' => array('application/pdf'), 'max' => 20 * 1024 * 1024)
        );
        if (!isset($rules[$type])) {
            return $this->responder(400, array('error' => 'El tipo de archivo solicitado no está permitido.'));
        }
        $rule = $rules[$type];
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ((int)$file['size'] < 1 || (int)$file['size'] > $rule['max']
            || !in_array($extension, $rule['extensions'], true)) {
            return $this->responder(400, array('error' => 'El archivo excede el tamaño permitido o su extensión no es válida.'));
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        $extensionMimes = array(
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'webp' => 'image/webp', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
            'pdf' => 'application/pdf'
        );
        if (!in_array($mime, $rule['mimes'], true) || $extensionMimes[$extension] !== $mime) {
            return $this->responder(400, array('error' => 'El contenido real del archivo no coincide con un tipo permitido.'));
        }

        $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads'
            . DIRECTORY_SEPARATOR . $rule['folder'];
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('No se pudo preparar el almacenamiento de archivos.');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
            throw new RuntimeException('No se pudo guardar el archivo subido.');
        }
        return $this->responder(201, array(
            'url' => '/Cursotopia/uploads/' . $rule['folder'] . '/' . $filename
        ));
    }

    public function panelProtegido() {
        $this->auth->verificarRol(array('student', 'admin'));
        return $this->responder(200, array(
            'status' => 200,
            'mensaje' => 'Acceso autorizado al panel protegido.'
        ));
    }

    public function procesarPagoStripe() {
        return $this->responder(410, array(
            'error' => 'Este endpoint de simulación fue retirado. Usa el flujo de inscripción y confirmación de Stripe.'
        ));
    }

    public function obtenerUsuarios() {
        $this->auth->verificarRol(array('admin'));
        $users = $this->users->obtenerTodos();
        $currentUserId = (int)$_SESSION['user_id'];
        foreach ($users as &$user) {
            $user['es_usuario_actual'] = (int)$user['id'] === $currentUserId;
        }
        unset($user);
        return $this->responder(200, $users);
    }

    public function bloquearUsuario() {
        $this->auth->verificarRol(array('admin'));
        $input = $this->leerJson();
        $id = $this->validarId(is_array($input) && isset($input['id']) ? $input['id'] : null);
        if ($id === null) {
            return $this->responder(400, array('error' => 'Se requiere un identificador de usuario válido.'));
        }
        if ($id === (int)$_SESSION['user_id']) {
            return $this->responder(403, array('error' => 'No puedes bloquear tu propia cuenta.'));
        }

        $result = $this->users->bloquear($id);
        if ($result === 'no_encontrado') {
            return $this->responder(404, array('error' => 'No se encontró el usuario.'));
        }
        if ($result === 'inactivo') {
            return $this->responder(409, array('error' => 'La cuenta está inactiva y no se puede bloquear.'));
        }
        if ($result === 'ya_bloqueado') {
            return $this->responder(409, array('error' => 'El usuario ya está bloqueado.'));
        }
        if ($result !== 'bloqueado') {
            return $this->responder(409, array('error' => 'No se pudo bloquear el usuario en su estado actual.'));
        }

        return $this->responder(200, array(
            'status' => 200,
            'mensaje' => 'Usuario bloqueado correctamente.'
        ));
    }

    public function desbloquearUsuario() {
        $this->auth->verificarRol(array('admin'));
        $input = $this->leerJson();
        $id = $this->validarId(is_array($input) && isset($input['id']) ? $input['id'] : null);
        if ($id === null) {
            return $this->responder(400, array('error' => 'Se requiere un identificador de usuario válido.'));
        }
        if ($id === (int)$_SESSION['user_id']) {
            return $this->responder(403, array('error' => 'No puedes modificar tu propia cuenta.'));
        }

        $result = $this->users->desbloquear($id);
        if ($result === 'no_encontrado') {
            return $this->responder(404, array('error' => 'No se encontró el usuario.'));
        }
        if ($result === 'no_bloqueado') {
            return $this->responder(409, array('error' => 'El usuario no está bloqueado.'));
        }
        if ($result === 'desbloqueado_inactivo') {
            return $this->responder(200, array(
                'status' => 200,
                'mensaje' => 'Usuario desbloqueado, pero permanece inactivo y no podrá iniciar sesión.'
            ));
        }
        if ($result !== 'desbloqueado') {
            return $this->responder(409, array('error' => 'No se pudo desbloquear el usuario en su estado actual.'));
        }

        return $this->responder(200, array(
            'status' => 200,
            'mensaje' => 'Usuario desbloqueado correctamente.'
        ));
    }

    public function obtenerCategorias($includeInactive = false) {
        return $this->responder(200, $this->categories->obtenerTodas($includeInactive));
    }

    public function guardarCategoria($id = null) {
        $input = $this->leerJson();
        if ($input === null) {
            return $this->responder(400, array('error' => 'El cuerpo de la solicitud debe ser JSON válido.'));
        }
        try {
            $categoryId = $this->categories->guardar(
                $input,
                (int)$_SESSION['user_id'],
                $id
            );
            if ($id !== null && $categoryId === false) {
                return $this->responder(404, array('error' => 'No se encontró la categoría activa.'));
            }
            return $this->responder($id === null ? 201 : 200, array(
                'id' => $categoryId,
                'mensaje' => $id === null ? 'Categoría creada.' : 'Categoría actualizada.'
            ));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return $this->responder(409, array('error' => 'Ya existe una categoría con ese nombre.'));
            }
            throw $exception;
        }
    }

    public function eliminarCategoria($id) {
        if (!$this->categories->eliminar($id)) {
            return $this->responder(404, array('error' => 'No se encontró la categoría.'));
        }
        return $this->responder(200, array('mensaje' => 'Categoría desactivada.'));
    }

    public function obtenerCursos($filters = array()) {
        try {
            return $this->responder(200, $this->courses->obtenerTodos($filters));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function obtenerCurso($id) {
        if ($id < 1) return $this->responder(400, array('error' => 'Se requiere un curso válido.'));
        if (session_status() === PHP_SESSION_NONE && !session_start()) {
            throw new RuntimeException('No se pudo iniciar la sesión.');
        }
        if (isset($_SESSION['user_id']) && isset($_SESSION['rol']) && $_SESSION['rol'] === 'student') {
            $enrolled = $this->learning->obtenerCursoInscrito((int)$_SESSION['user_id'], $id);
            if ($enrolled) return $this->responder(200, $enrolled);
        }
        $course = $this->courses->obtenerPublico($id);
        if (!$course) {
            return $this->responder(404, array('error' => 'No se encontró el curso activo.'));
        }
        $publicComments = $this->comments->obtenerPorCurso($id)['comentarios'];
        $course['comentarios'] = array_values(array_map(function ($comment) {
            return array(
                'estudiante' => $comment['estudiante'],
                'avatar' => $comment['avatar'],
                'comentario' => $comment['comentario'],
                'calificacion' => $comment['calificacion'],
                'fecha_creacion' => $comment['fecha_creacion']
            );
        }, array_filter($publicComments, function ($comment) {
            return (int)$comment['eliminado'] === 0;
        })));
        $course['niveles'] = array_values(array_map(function ($level) {
            return array('titulo' => $level['titulo']);
        }, $course['niveles']));
        return $this->responder(200, $course);
    }

    public function obtenerCursoCompra($id) {
        if ($id < 1) return $this->responder(400, array('error' => 'Se requiere un curso válido.'));
        $course = $this->courses->obtenerParaCompra($id);
        if (!$course) return $this->responder(404, array('error' => 'No se encontró el curso activo.'));
        return $this->responder(200, $course);
    }

    public function obtenerCursosInstructor() {
        return $this->responder(200, $this->courses->obtenerInstructor((int)$_SESSION['user_id']));
    }

    public function obtenerVentasInstructor() {
        return $this->responder(200, $this->learning->obtenerVentasInstructor((int)$_SESSION['user_id']));
    }

    public function obtenerReporteVentasInstructor($filters) {
        try {
            return $this->responder(
                200,
                $this->learning->obtenerReporteVentasInstructor((int)$_SESSION['user_id'], $filters)
            );
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function obtenerReporteUsuarios($type) {
        try {
            return $this->responder(200, $this->users->obtenerReporte($type));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function obtenerKardex($filters) {
        try {
            return $this->responder(200, $this->learning->obtenerKardex((int)$_SESSION['user_id'], $filters));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function obtenerComentarios($courseId) {
        if (session_status() === PHP_SESSION_NONE && !session_start()) {
            throw new RuntimeException('No se pudo iniciar la sesión para consultar permisos de reseña.');
        }
        $result = $this->comments->obtenerPorCurso($courseId);
        $result['puede_comentar'] = isset($_SESSION['user_id'])
            && isset($_SESSION['rol']) && $_SESSION['rol'] === 'student'
            && $this->comments->puedeComentar((int)$_SESSION['user_id'], $courseId);
        return $this->responder(200, $result);
    }

    public function guardarComentario() {
        $input = $this->leerJson();
        if ($input === null || !isset($input['curso_id'], $input['comentario'], $input['calificacion'])) {
            return $this->responder(400, array('error' => 'Se requiere curso_id, comentario y calificación.'));
        }
        $courseId = $this->validarId($input['curso_id']);
        if ($courseId === null) {
            return $this->responder(400, array('error' => 'El curso seleccionado no es válido.'));
        }
        try {
            $id = $this->comments->guardar(
                (int)$_SESSION['user_id'],
                $courseId,
                $input['comentario'],
                $input['calificacion']
            );
            return $this->responder(201, array('id' => $id, 'mensaje' => 'Tu reseña fue publicada.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(403, array('error' => $exception->getMessage()));
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return $this->responder(409, array('error' => 'Ya publicaste una reseña para este curso.'));
            }
            throw $exception;
        }
    }

    public function comentariosAdmin() {
        return $this->responder(200, $this->comments->listarAdmin());
    }

    public function eliminarComentario($commentId) {
        $input = $this->leerJson();
        if ($input === null || !isset($input['causa'])) {
            return $this->responder(400, array('error' => 'Escribe la causa de eliminación.'));
        }
        try {
            if (!$this->comments->eliminar($commentId, (int)$_SESSION['user_id'], $input['causa'])) {
                return $this->responder(404, array('error' => 'El comentario no existe o ya fue eliminado.'));
            }
            return $this->responder(200, array('mensaje' => 'Comentario eliminado lógicamente.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function obtenerConversacion($courseId, $otherUserId) {
        try {
            $conversation = $this->messages->obtenerConversacion(
                (int)$_SESSION['user_id'],
                $otherUserId,
                $courseId
            );
            $conversation['usuario_id'] = (int)$_SESSION['user_id'];
            return $this->responder(200, $conversation);
        } catch (InvalidArgumentException $exception) {
            return $this->responder(403, array('error' => $exception->getMessage()));
        }
    }

    public function obtenerBandejaMensajes() {
        try {
            return $this->responder(200, $this->messages->obtenerBandeja((int)$_SESSION['user_id']));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(403, array('error' => $exception->getMessage()));
        }
    }

    public function enviarMensaje() {
        $input = $this->leerJson();
        if ($input === null || !isset($input['curso_id'], $input['destinatario_id'], $input['mensaje'])) {
            return $this->responder(400, array('error' => 'Se requiere curso, destinatario y mensaje.'));
        }
        $courseId = $this->validarId($input['curso_id']);
        $otherUserId = $this->validarId($input['destinatario_id']);
        if ($courseId === null || $otherUserId === null) {
            return $this->responder(400, array('error' => 'El curso o destinatario no es válido.'));
        }
        try {
            $id = $this->messages->enviar(
                (int)$_SESSION['user_id'],
                $otherUserId,
                $courseId,
                $input['mensaje']
            );
            return $this->responder(201, array('id' => $id, 'mensaje' => 'Mensaje enviado.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(403, array('error' => $exception->getMessage()));
        }
    }

    public function crearCurso() {
        $input = $this->leerJson();
        if ($input === null) {
            return $this->responder(400, array('error' => 'El cuerpo de la solicitud debe ser JSON válido.'));
        }
        try {
            $id = $this->courses->crear($input, (int)$_SESSION['user_id']);
            return $this->responder(201, array('id' => $id, 'mensaje' => 'Curso publicado.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return $this->responder(409, array('error' => 'No se pudo guardar el curso por una categoría u orden de nivel duplicado.'));
            }
            throw $exception;
        }
    }

    public function actualizarCurso($id) {
        $input = $this->leerJson();
        if ($input === null) {
            return $this->responder(400, array('error' => 'El cuerpo de la solicitud debe ser JSON válido.'));
        }
        try {
            if (!$this->courses->actualizar($id, $input, (int)$_SESSION['user_id'])) {
                return $this->responder(404, array('error' => 'No se encontró el curso del instructor.'));
            }
            return $this->responder(200, array('mensaje' => 'Curso actualizado.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function darDeBajaCurso($id) {
        if (!$this->courses->desactivar($id, (int)$_SESSION['user_id'])) {
            return $this->responder(404, array('error' => 'No se encontró un curso activo de este instructor.'));
        }
        return $this->responder(200, array('mensaje' => 'Curso dado de baja; se conserva en historiales y reportes.'));
    }

    public function crearNivel() {
        $input = $this->leerJson();
        if ($input === null || !isset($input['curso_id'])) {
            return $this->responder(400, array('error' => 'Se requiere curso_id y los datos del nivel.'));
        }
        $courseId = $this->validarId($input['curso_id']);
        if ($courseId === null) {
            return $this->responder(400, array('error' => 'curso_id no es válido.'));
        }
        try {
            $id = $this->courses->agregarNivel($courseId, $input, (int)$_SESSION['user_id']);
            if ($id === false) {
                return $this->responder(404, array('error' => 'No se encontró el curso del instructor.'));
            }
            return $this->responder(201, array('id' => $id, 'mensaje' => 'Nivel agregado.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function actualizarNivel($id) {
        $input = $this->leerJson();
        if ($input === null) {
            return $this->responder(400, array('error' => 'El cuerpo de la solicitud debe ser JSON válido.'));
        }
        try {
            if (!$this->courses->actualizarNivel($id, $input, (int)$_SESSION['user_id'])) {
                return $this->responder(404, array('error' => 'No se encontró el nivel del instructor.'));
            }
            return $this->responder(200, array('mensaje' => 'Nivel actualizado.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function darDeBajaNivel($id) {
        try {
            if (!$this->courses->desactivarNivel($id, (int)$_SESSION['user_id'])) {
                return $this->responder(404, array('error' => 'No se encontró el nivel del instructor.'));
            }
            return $this->responder(200, array('mensaje' => 'Nivel desactivado.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        }
    }

    public function stripeConfig() {
        try {
            return $this->responder(200, array('publishable_key' => $this->stripe->obtenerClavePublica()));
        } catch (RuntimeException $exception) {
            return $this->responder(503, array(
                'error' => 'Pago con tarjeta no disponible. Configura STRIPE_SECRET_KEY y STRIPE_PUBLISHABLE_KEY en Apache/PHP con el mismo modo.'
            ));
        }
    }

    public function crearCompra() {
        $input = $this->leerJson();
        if ($input === null || !isset($input['curso_id'])) {
            return $this->responder(400, array('error' => 'Se requiere curso_id.'));
        }
        $courseId = $this->validarId($input['curso_id']);
        $levelId = isset($input['nivel_id']) && $input['nivel_id'] !== null
            ? $this->validarId($input['nivel_id']) : null;
        if ($courseId === null || (isset($input['nivel_id']) && $input['nivel_id'] !== null && $levelId === null)) {
            return $this->responder(400, array('error' => 'El curso o nivel seleccionado no es válido.'));
        }

        try {
            $quote = $this->learning->cotizar(
                (int)$_SESSION['user_id'],
                $courseId,
                $levelId
            );
            if (!$quote) {
                return $this->responder(404, array('error' => 'El curso no está disponible.'));
            }
            $method = isset($input['forma_pago']) ? $input['forma_pago'] : null;
            if ($method === null && (float)$quote['monto'] === 0.0) {
                $method = 'gratis';
            }

            $pending = $this->learning->obtenerCompraPendiente(
                (int)$_SESSION['user_id'],
                $courseId,
                $levelId
            );
            if ($pending) {
                if ($pending['forma_pago'] !== $method) {
                    return $this->responder(409, array(
                        'error' => 'Ya existe una compra pendiente con otra forma de pago.'
                    ));
                }
                if ($pending['forma_pago'] === 'transferencia') {
                    return $this->responder(202, array(
                        'pago_id' => (int)$pending['id'],
                        'estado' => 'pendiente',
                        'monto' => $pending['monto'],
                        'moneda' => $pending['moneda'],
                        'forma_pago' => 'transferencia'
                    ));
                }
                if ($pending['forma_pago'] === 'stripe') {
                    $existingIntent = $this->stripe->obtenerIntento($pending['transaccion_externa']);
                    if (isset($existingIntent['status']) && $existingIntent['status'] === 'canceled') {
                        if (!$this->learning->marcarPagoFallido((int)$pending['id'])) {
                            return $this->responder(409, array('error' => 'El pago cambió de estado. Actualiza la página e inténtalo de nuevo.'));
                        }
                    } else {
                        $metadata = isset($existingIntent['metadata']) ? $existingIntent['metadata'] : array();
                        $expectedAmount = (int)round((float)$pending['monto'] * 100);
                        if (empty($existingIntent['client_secret'])
                            || !isset($existingIntent['amount'], $existingIntent['currency'])
                            || (int)$existingIntent['amount'] !== $expectedAmount
                            || strtolower($existingIntent['currency']) !== 'mxn'
                            || !isset($metadata['user_id'], $metadata['course_id'])
                            || (int)$metadata['user_id'] !== (int)$pending['usuario_id']
                            || (int)$metadata['course_id'] !== (int)$pending['curso_id']
                            || ($pending['nivel_id'] !== null
                                && (!isset($metadata['level_id'])
                                    || (int)$metadata['level_id'] !== (int)$pending['nivel_id']))) {
                            return $this->responder(409, array('error' => 'El intento de pago pendiente no coincide con esta compra.'));
                        }
                        if (isset($existingIntent['status']) && $existingIntent['status'] === 'succeeded') {
                            if (!$this->stripeIntentMatchesPayment($existingIntent, $pending)
                                || !$this->learning->confirmarStripe((int)$pending['id'])) {
                                return $this->responder(409, array('error' => 'No se pudo confirmar el pago de Stripe.'));
                            }
                            return $this->responder(201, array(
                                'pago_id' => (int)$pending['id'],
                                'estado' => 'confirmado',
                                'monto' => $pending['monto'],
                                'moneda' => $pending['moneda'],
                                'forma_pago' => 'stripe'
                            ));
                        }
                        return $this->responder(202, array(
                            'pago_id' => (int)$pending['id'],
                            'estado' => 'pendiente',
                            'monto' => $pending['monto'],
                            'moneda' => $pending['moneda'],
                            'forma_pago' => 'stripe',
                            'client_secret' => $existingIntent['client_secret'],
                            'publishable_key' => $this->stripe->obtenerClavePublica()
                        ));
                    }
                }
            }

            if ($method === 'stripe') {
                if ((float)$quote['monto'] <= 0) {
                    return $this->responder(400, array('error' => 'No se necesita Stripe para una compra gratuita.'));
                }
                $publicKey = $this->stripe->obtenerClavePublica();
                $intent = $this->stripe->crearIntento($quote['monto'], array(
                    'user_id' => (int)$_SESSION['user_id'],
                    'course_id' => $courseId,
                    'level_id' => $levelId === null ? '' : $levelId
                ));
                $purchase = $this->learning->comprar(
                    (int)$_SESSION['user_id'],
                    $courseId,
                    $levelId,
                    'stripe',
                    $intent['id'],
                    $quote['monto']
                );
                $purchase['client_secret'] = $intent['client_secret'];
                $purchase['publishable_key'] = $publicKey;
                return $this->responder(202, $purchase);
            }

            $purchase = $this->learning->comprar(
                (int)$_SESSION['user_id'],
                $courseId,
                $levelId,
                $method
            );
            return $this->responder($purchase['estado'] === 'confirmado' ? 201 : 202, $purchase);
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                return $this->responder(409, array('error' => 'Ya existe una compra para este nivel o curso.'));
            }
            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->responder(503, array(
                'error' => 'No se pudo completar el pago con Stripe. Verifica la configuración del servidor e inténtalo de nuevo.'
            ));
        }
    }

    public function confirmarCompraStripe() {
        $input = $this->leerJson();
        if ($input === null || !isset($input['payment_intent_id']) || !is_string($input['payment_intent_id'])) {
            return $this->responder(400, array('error' => 'Se requiere un identificador de Stripe válido.'));
        }

        try {
            $payment = $this->learning->obtenerCompraStripe(
                (int)$_SESSION['user_id'],
                $input['payment_intent_id']
            );
            if (!$payment) {
                return $this->responder(404, array('error' => 'No se encontró el intento de pago.'));
            }
            $intent = $this->stripe->obtenerIntento($input['payment_intent_id']);
            if (!$this->stripeIntentMatchesPayment($intent, $payment)) {
                return $this->responder(409, array('error' => 'Stripe todavía no confirma el pago o los datos no coinciden.'));
            }
            if (!$this->learning->confirmarStripe((int)$payment['id'])) {
                return $this->responder(409, array('error' => 'El pago no pudo asociarse con la compra pendiente.'));
            }
            return $this->responder(200, array('estado' => 'confirmado', 'mensaje' => 'Pago confirmado por Stripe.'));
        } catch (InvalidArgumentException $exception) {
            return $this->responder(400, array('error' => $exception->getMessage()));
        } catch (PDOException $exception) {
            throw $exception;
        } catch (RuntimeException $exception) {
            return $this->responder(503, array('error' => 'No se pudo verificar el pago con Stripe.'));
        }
    }

    public function misCursos() {
        return $this->responder(200, $this->learning->obtenerMisCursos((int)$_SESSION['user_id']));
    }

    public function miCurso($id) {
        $course = $this->learning->obtenerCursoInscrito((int)$_SESSION['user_id'], $id);
        if (!$course) {
            return $this->responder(404, array('error' => 'No existe una inscripción activa a este curso.'));
        }
        return $this->responder(200, $course);
    }

    public function obtenerNivelInscrito($courseId, $levelId) {
        $level = $this->learning->obtenerNivelInscrito(
            (int)$_SESSION['user_id'],
            $courseId,
            $levelId
        );
        if (!$level) {
            return $this->responder(403, array('error' => 'No tienes acceso a este nivel.'));
        }
        return $this->responder(200, $level);
    }

    public function guardarAvance() {
        $input = $this->leerJson();
        if ($input === null || !isset($input['curso_id'], $input['nivel_id'], $input['porcentaje'])) {
            return $this->responder(400, array('error' => 'Se requiere curso_id, nivel_id y porcentaje.'));
        }
        $courseId = $this->validarId($input['curso_id']);
        $levelId = $this->validarId($input['nivel_id']);
        if ($courseId === null || $levelId === null) {
            return $this->responder(400, array('error' => 'El curso o nivel no es válido.'));
        }
        try {
            $result = $this->learning->guardarAvance(
                (int)$_SESSION['user_id'],
                $courseId,
                $levelId,
                $input['porcentaje']
            );
            return $this->responder(200, $result);
        } catch (InvalidArgumentException $exception) {
            return $this->responder(403, array('error' => $exception->getMessage()));
        }
    }

    public function obtenerCertificado($id) {
        $certificate = $this->learning->obtenerCertificado((int)$_SESSION['user_id'], $id);
        if (!$certificate) {
            return $this->responder(404, array('error' => 'No se encontró el certificado.'));
        }
        return $this->responder(200, $certificate);
    }

    public function pagosPendientes() {
        return $this->responder(200, $this->learning->listarTransferenciasPendientes());
    }

    public function confirmarTransferencia() {
        $input = $this->leerJson();
        if ($input === null || !isset($input['pago_id'])) {
            return $this->responder(400, array('error' => 'Se requiere pago_id.'));
        }
        $id = $this->validarId($input['pago_id']);
        if ($id === null) {
            return $this->responder(400, array('error' => 'pago_id no es válido.'));
        }
        if (!$this->learning->confirmarTransferencia($id)) {
            return $this->responder(404, array('error' => 'No se encontró una transferencia pendiente.'));
        }
        return $this->responder(200, array('mensaje' => 'Transferencia validada; la inscripción ya tiene acceso.'));
    }

    private function validarId($value) {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }
        $id = filter_var((string)$value, FILTER_VALIDATE_INT);
        return $id !== false && $id > 0 ? (int)$id : null;
    }

    private function leerJson() {
        $raw = file_get_contents('php://input');
        $input = json_decode($raw, true);
        return is_array($input) ? $input : null;
    }

    private function responder($status, $payload) {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }

    private function stripeIntentMatchesPayment($intent, $payment) {
        $metadata = isset($intent['metadata']) ? $intent['metadata'] : array();
        $expectedAmount = (int)round((float)$payment['monto'] * 100);
        if (!isset($intent['status'], $intent['amount'], $intent['currency'])
            || $intent['status'] !== 'succeeded'
            || (int)$intent['amount'] !== $expectedAmount
            || strtolower($intent['currency']) !== 'mxn'
            || !isset($metadata['user_id'], $metadata['course_id'])
            || (int)$metadata['user_id'] !== (int)$payment['usuario_id']
            || (int)$metadata['course_id'] !== (int)$payment['curso_id']) {
            return false;
        }
        if ($payment['nivel_id'] === null) {
            return !isset($metadata['level_id']) || $metadata['level_id'] === '';
        }
        return isset($metadata['level_id'])
            && (int)$metadata['level_id'] === (int)$payment['nivel_id'];
    }
}
