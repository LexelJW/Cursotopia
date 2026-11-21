<?php

class CorsMiddleware {
    private $allowedOrigins;

    public function __construct($allowedOrigins) {
        $this->allowedOrigins = (array)$allowedOrigins;
    }

    public function handle($requestMethod, $origin) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');

        if ($origin !== null && $origin !== '') {
            if (!in_array($origin, $this->allowedOrigins, true)) {
                http_response_code(403);
                echo json_encode(array(
                    'status' => 403,
                    'error' => 'Origen no autorizado.'
                ), JSON_UNESCAPED_UNICODE);
                exit();
            }

            header('Access-Control-Allow-Origin: ' . $origin);
        }

        if ($requestMethod === 'OPTIONS') {
            http_response_code(204);
            exit();
        }
    }
}
