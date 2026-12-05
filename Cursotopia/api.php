<?php

ini_set('display_errors', '0');
error_reporting(E_ALL);

require_once __DIR__ . '/middlewares/CorsMiddleware.php';

$cors = new CorsMiddleware(array(
    'http://localhost',
    'http://127.0.0.1'
));
$cors->handle(
    isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET',
    isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : null
);

require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/models/Models.php';
require_once __DIR__ . '/models/CommerceModels.php';
require_once __DIR__ . '/services/StripePaymentGateway.php';
require_once __DIR__ . '/middlewares/AuthMiddleware.php';
require_once __DIR__ . '/controllers/ApiController.php';

function apiQueryId($name) {
    if (!isset($_GET[$name]) || (!is_string($_GET[$name]) && !is_int($_GET[$name]))) {
        return 0;
    }
    $value = filter_var((string)$_GET[$name], FILTER_VALIDATE_INT);
    return $value !== false && $value > 0 ? (int)$value : 0;
}

try {
    $action = isset($_GET['action']) ? $_GET['action'] : '';
    $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
    $auth = new AuthMiddleware();

    if ($action === 'logout' && $method === 'POST') {
        $auth->cerrarSesion();
        exit();
    }

    $connection = (new Database())->getConnection();
    $users = new User($connection);
    $auth = new AuthMiddleware($users);
    $courses = new CourseModel($connection);
    $categories = new CategoryModel($connection);
    $learning = new LearningModel($connection);
    $comments = new CommentModel($connection);
    $messages = new MessageModel($connection);
    $stripe = new StripePaymentGateway();
    $controller = new ApiController($users, $courses, $categories, $learning, $comments, $messages, $stripe, $auth);

    if ($action === 'perfil' && $method === 'GET') {
        $auth->verificarRol(array('student', 'teacher', 'admin'));
        $controller->obtenerPerfil();
    } elseif ($action === 'perfil' && $method === 'PUT') {
        $auth->verificarRol(array('student', 'teacher', 'admin'));
        $controller->actualizarPerfil();
    } elseif ($action === 'subir-archivo' && $method === 'POST') {
        $auth->verificarRol(array('student', 'teacher', 'admin'));
        $controller->subirArchivo();
    } elseif ($action === 'usuarios' && $method === 'POST') {
        $controller->registrarUsuario();
    } elseif ($action === 'usuarios' && $method === 'GET') {
        $auth->verificarRol(array('admin'));
        $controller->obtenerUsuarios();
    } elseif ($action === 'bloquear-usuario' && $method === 'POST') {
        $auth->verificarRol(array('admin'));
        $controller->bloquearUsuario();
    } elseif ($action === 'login' && $method === 'POST') {
        $controller->loginUsuario();
    } elseif ($action === 'desbloquear-usuario' && $method === 'POST') {
        $auth->verificarRol(array('admin'));
        $controller->desbloquearUsuario();
    } elseif ($action === 'categorias' && $method === 'GET') {
        $controller->obtenerCategorias(false);
    } elseif ($action === 'categorias-admin' && $method === 'GET') {
        $auth->verificarRol(array('admin'));
        $controller->obtenerCategorias(true);
    } elseif ($action === 'categorias-historial' && $method === 'GET') {
        $auth->verificarRol(array('student', 'teacher'));
        $controller->obtenerCategorias(true);
    } elseif ($action === 'categorias' && $method === 'POST') {
        $auth->verificarRol(array('admin'));
        $controller->guardarCategoria();
    } elseif ($action === 'categorias' && $method === 'PUT') {
        $auth->verificarRol(array('admin'));
        $categoryId = apiQueryId('id');
        if ($categoryId < 1) {
            http_response_code(400);
            echo json_encode(array('error' => 'Se requiere un id de categoría válido.'), JSON_UNESCAPED_UNICODE);
        } else {
            $controller->guardarCategoria($categoryId);
        }
    } elseif ($action === 'categorias' && $method === 'DELETE') {
        $auth->verificarRol(array('admin'));
        $controller->eliminarCategoria(apiQueryId('id'));
    } elseif ($action === 'panel' && $method === 'GET') {
        $controller->panelProtegido();
    } elseif ($action === 'pago-stripe' && $method === 'POST') {
        $controller->procesarPagoStripe();
    } elseif ($action === 'stripe-config' && $method === 'GET') {
        $controller->stripeConfig();
    } elseif ($action === 'curso-compra' && $method === 'GET') {
        $auth->verificarRol(array('student'));
        $controller->obtenerCursoCompra(apiQueryId('id'));
    } elseif ($action === 'cursos' && $method === 'GET' && isset($_GET['id'])) {
        $controller->obtenerCurso(apiQueryId('id'));
    } elseif ($action === 'cursos' && $method === 'GET') {
        $controller->obtenerCursos(array(
            'q' => isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '',
            'instructor' => isset($_GET['instructor']) ? $_GET['instructor'] : '',
            'categoria_id' => isset($_GET['categoria_id']) && is_string($_GET['categoria_id']) ? $_GET['categoria_id'] : null,
            'desde' => isset($_GET['desde']) && is_string($_GET['desde']) ? $_GET['desde'] : null,
            'hasta' => isset($_GET['hasta']) && is_string($_GET['hasta']) ? $_GET['hasta'] : null,
            'orden' => isset($_GET['orden']) && is_string($_GET['orden']) ? $_GET['orden'] : 'recientes'
        ));
    } elseif ($action === 'cursos' && $method === 'POST') {
        $auth->verificarRol(array('teacher'));
        $controller->crearCurso();
    } elseif ($action === 'cursos' && $method === 'PUT') {
        $auth->verificarRol(array('teacher'));
        $controller->actualizarCurso(apiQueryId('id'));
    } elseif ($action === 'cursos' && $method === 'DELETE') {
        $auth->verificarRol(array('teacher'));
        $controller->darDeBajaCurso(apiQueryId('id'));
    } elseif ($action === 'mis-cursos-instructor' && $method === 'GET') {
        $auth->verificarRol(array('teacher'));
        $controller->obtenerCursosInstructor();
    } elseif ($action === 'ventas-instructor' && $method === 'GET') {
        $auth->verificarRol(array('teacher'));
        $controller->obtenerVentasInstructor();
    } elseif ($action === 'reporte-ventas-instructor' && $method === 'GET') {
        $auth->verificarRol(array('teacher'));
        $controller->obtenerReporteVentasInstructor(array(
            'desde' => isset($_GET['desde']) ? $_GET['desde'] : '',
            'hasta' => isset($_GET['hasta']) ? $_GET['hasta'] : '',
            'categoria_id' => isset($_GET['categoria_id']) ? $_GET['categoria_id'] : '',
            'activo' => isset($_GET['activo']) ? $_GET['activo'] : 'todos'
        ));
    } elseif ($action === 'reporte-usuarios' && $method === 'GET') {
        $auth->verificarRol(array('admin'));
        $controller->obtenerReporteUsuarios(isset($_GET['tipo']) ? $_GET['tipo'] : '');
    } elseif ($action === 'kardex' && $method === 'GET') {
        $auth->verificarRol(array('student'));
        $controller->obtenerKardex(array(
            'desde' => isset($_GET['desde']) ? $_GET['desde'] : '',
            'hasta' => isset($_GET['hasta']) ? $_GET['hasta'] : '',
            'categoria_id' => isset($_GET['categoria_id']) ? $_GET['categoria_id'] : '',
            'activo' => isset($_GET['activo']) ? $_GET['activo'] : 'todos',
            'terminados' => isset($_GET['terminados']) ? $_GET['terminados'] : 'todos'
        ));
    } elseif ($action === 'comentarios' && $method === 'GET') {
        $courseId = apiQueryId('curso_id');
        if ($courseId < 1) {
            http_response_code(400);
            echo json_encode(array('error' => 'Se requiere un curso válido.'), JSON_UNESCAPED_UNICODE);
        } else {
            $controller->obtenerComentarios($courseId);
        }
    } elseif ($action === 'comentarios' && $method === 'POST') {
        $auth->verificarRol(array('student'));
        $controller->guardarComentario();
    } elseif ($action === 'comentarios-admin' && $method === 'GET') {
        $auth->verificarRol(array('admin'));
        $controller->comentariosAdmin();
    } elseif ($action === 'comentario' && $method === 'DELETE') {
        $auth->verificarRol(array('admin'));
        $commentId = apiQueryId('id');
        if ($commentId < 1) {
            http_response_code(400);
            echo json_encode(array('error' => 'Se requiere un id de comentario válido.'), JSON_UNESCAPED_UNICODE);
        } else {
            $controller->eliminarComentario($commentId);
        }
    } elseif ($action === 'bandeja-mensajes' && $method === 'GET') {
        $auth->verificarRol(array('student', 'teacher'));
        $controller->obtenerBandejaMensajes();
    } elseif ($action === 'mensajes' && $method === 'GET') {
        $auth->verificarRol(array('student', 'teacher'));
        $courseId = apiQueryId('curso_id');
        $otherUserId = apiQueryId('usuario_id');
        if ($courseId < 1 || $otherUserId < 1) {
            http_response_code(400);
            echo json_encode(array('error' => 'Se requiere curso_id y usuario_id válidos.'), JSON_UNESCAPED_UNICODE);
        } else {
            $controller->obtenerConversacion($courseId, $otherUserId);
        }
    } elseif ($action === 'mensajes' && $method === 'POST') {
        $auth->verificarRol(array('student', 'teacher'));
        $controller->enviarMensaje();
    } elseif ($action === 'niveles' && $method === 'POST') {
        $auth->verificarRol(array('teacher'));
        $controller->crearNivel();
    } elseif ($action === 'niveles' && $method === 'PUT') {
        $auth->verificarRol(array('teacher'));
        $controller->actualizarNivel(apiQueryId('id'));
    } elseif ($action === 'niveles' && $method === 'DELETE') {
        $auth->verificarRol(array('teacher'));
        $controller->darDeBajaNivel(apiQueryId('id'));
    } elseif ($action === 'inscripciones' && $method === 'POST') {
        $auth->verificarRol(array('student'));
        $controller->crearCompra();
    } elseif ($action === 'confirmar-stripe' && $method === 'POST') {
        $auth->verificarRol(array('student'));
        $controller->confirmarCompraStripe();
    } elseif ($action === 'mis-cursos' && $method === 'GET') {
        $auth->verificarRol(array('student'));
        $controller->misCursos();
    } elseif ($action === 'mi-curso' && $method === 'GET') {
        $auth->verificarRol(array('student'));
        $controller->miCurso(apiQueryId('id'));
    } elseif ($action === 'nivel' && $method === 'GET') {
        $auth->verificarRol(array('student'));
        $controller->obtenerNivelInscrito(
            apiQueryId('curso_id'),
            apiQueryId('nivel_id')
        );
    } elseif ($action === 'avance' && $method === 'POST') {
        $auth->verificarRol(array('student'));
        $controller->guardarAvance();
    } elseif ($action === 'certificado' && $method === 'GET') {
        $auth->verificarRol(array('student'));
        $controller->obtenerCertificado(apiQueryId('id'));
    } elseif ($action === 'pagos-pendientes' && $method === 'GET') {
        $auth->verificarRol(array('admin'));
        $controller->pagosPendientes();
    } elseif ($action === 'confirmar-transferencia' && $method === 'POST') {
        $auth->verificarRol(array('admin'));
        $controller->confirmarTransferencia();
    } elseif (in_array($action, array(
        'usuarios', 'login', 'logout', 'bloquear-usuario', 'desbloquear-usuario', 'panel', 'pago-stripe',
        'stripe-config', 'perfil', 'subir-archivo', 'curso-compra', 'cursos', 'mis-cursos-instructor', 'ventas-instructor',
        'reporte-ventas-instructor', 'reporte-usuarios', 'kardex', 'comentarios',
        'comentarios-admin', 'comentario', 'mensajes', 'categorias',
        'categorias-admin', 'categorias-historial', 'bandeja-mensajes', 'niveles', 'inscripciones', 'confirmar-stripe',
        'mis-cursos', 'mi-curso', 'nivel', 'avance', 'certificado',
        'pagos-pendientes', 'confirmar-transferencia'
    ), true)) {
        http_response_code(405);
        echo json_encode(array('status' => 405, 'error' => 'Método HTTP no permitido.'), JSON_UNESCAPED_UNICODE);
    } else {
        http_response_code(404);
        echo json_encode(array('status' => 404, 'error' => 'Endpoint no encontrado.'), JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    http_response_code(500);
    echo json_encode(array(
        'status' => 500,
        'error' => 'Ocurrió un error interno. Intente nuevamente más tarde.'
    ), JSON_UNESCAPED_UNICODE);
}
