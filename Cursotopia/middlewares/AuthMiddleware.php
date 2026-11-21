<?php

class AuthMiddleware {
    private $users;

    public function __construct(UserRepositoryInterface $users = null) {
        $this->users = $users;
    }

    public function verificarSesion() {
        if (session_status() === PHP_SESSION_NONE) {
            if (!session_start()) {
                http_response_code(500);
                echo json_encode(array('status' => 500, 'error' => 'No se pudo iniciar la sesión.'));
                exit();
            }

        }

        if (empty($_SESSION['user_id']) || empty($_SESSION['rol'])) {
            http_response_code(401);
            echo json_encode(array(
                "status" => 401,
                "error" => "Acceso no autorizado. Debe iniciar sesión."
            ), JSON_UNESCAPED_UNICODE);
            exit();
        }

        if ($this->users !== null
            && !$this->users->puedeAcceder((int)$_SESSION['user_id'], $_SESSION['rol'])) {
            $_SESSION = array();
            session_destroy();
            http_response_code(401);
            echo json_encode(array(
                'status' => 401,
                'error' => 'La cuenta está inactiva o bloqueada. Inicie sesión nuevamente cuando esté habilitada.'
            ), JSON_UNESCAPED_UNICODE);
            exit();
        }
    }

    public function verificarRol($rolesPermitidos) {
        $this->verificarSesion();
        $rolesPermitidos = (array)$rolesPermitidos;

        if (!in_array($_SESSION['rol'], $rolesPermitidos, true)) {
            http_response_code(403);
            echo json_encode(array(
                'status' => 403,
                'error' => 'Permisos insuficientes para realizar esta acción.'
            ), JSON_UNESCAPED_UNICODE);
            exit();
        }
    }

    public function cerrarSesion() {
        if (session_status() === PHP_SESSION_NONE && !session_start()) {
            http_response_code(500);
            echo json_encode(array('status' => 500, 'error' => 'No se pudo iniciar la sesión.'));
            exit();
        }

        $_SESSION = array();
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        http_response_code(200);
        echo json_encode(array('status' => 200, 'mensaje' => 'Sesión cerrada.'), JSON_UNESCAPED_UNICODE);
    }
}