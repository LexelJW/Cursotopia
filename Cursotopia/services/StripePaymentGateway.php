<?php

interface StripePaymentGatewayInterface {
    public function obtenerClavePublica();
    public function crearIntento($amount, $metadata);
    public function obtenerIntento($intentId);
}

class StripePaymentGateway implements StripePaymentGatewayInterface {
    private $secretKey;
    private $publishableKey;

    public function __construct($secretKey = null, $publishableKey = null) {
        $this->secretKey = $secretKey !== null
            ? (is_string($secretKey) ? trim($secretKey) : '')
            : $this->leerVariableEntorno('STRIPE_SECRET_KEY');
        $this->publishableKey = $publishableKey !== null
            ? (is_string($publishableKey) ? trim($publishableKey) : '')
            : $this->leerVariableEntorno('STRIPE_PUBLISHABLE_KEY');
    }

    public function obtenerClavePublica() {
        $this->validarConfiguracion();
        return $this->publishableKey;
    }

    public function crearIntento($amount, $metadata) {
        $this->validarConfiguracion();
        $data = array(
            'amount' => (int)round((float)$amount * 100),
            'currency' => 'mxn',
            'automatic_payment_methods[enabled]' => 'true'
        );
        foreach ($metadata as $key => $value) {
            $data['metadata[' . $key . ']'] = (string)$value;
        }

        $response = $this->solicitar(
            'POST',
            'https://api.stripe.com/v1/payment_intents',
            http_build_query($data)
        );
        if (empty($response['id']) || empty($response['client_secret'])) {
            throw new RuntimeException('Stripe devolvió una respuesta de pago incompleta.');
        }
        return $response;
    }

    public function obtenerIntento($intentId) {
        $this->validarConfiguracion();
        if (!is_string($intentId) || !preg_match('/^pi_[A-Za-z0-9]+$/', $intentId)) {
            throw new InvalidArgumentException('El identificador de pago de Stripe no es válido.');
        }
        return $this->solicitar(
            'GET',
            'https://api.stripe.com/v1/payment_intents/' . rawurlencode($intentId)
        );
    }

    private function validarConfiguracion() {
        $secretMode = $this->modoClave($this->secretKey, 'sk_');
        $publishableMode = $this->modoClave($this->publishableKey, 'pk_');
        if ($secretMode === null || $publishableMode === null || $secretMode !== $publishableMode) {
            throw new RuntimeException(
                'Stripe requiere STRIPE_SECRET_KEY y STRIPE_PUBLISHABLE_KEY válidas y del mismo modo (test o live).'
            );
        }
    }

    private function leerVariableEntorno($name) {
        $value = getenv($name);
        if (($value === false || $value === '') && isset($_SERVER[$name])) {
            $value = $_SERVER[$name];
        }
        return is_string($value) ? trim($value) : '';
    }

    private function modoClave($key, $prefix) {
        if (!is_string($key)) {
            return null;
        }
        if (strpos($key, $prefix . 'test_') === 0 && strlen($key) > strlen($prefix . 'test_')) {
            return 'test';
        }
        if (strpos($key, $prefix . 'live_') === 0 && strlen($key) > strlen($prefix . 'live_')) {
            return 'live';
        }
        return null;
    }

    private function solicitar($method, $url, $body = null) {
        $headers = array(
            'Authorization: Bearer ' . $this->secretKey,
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json'
        );
        if ($method === 'POST') {
            $headers[] = 'Idempotency-Key: ' . bin2hex(random_bytes(16));
        }
        $options = array(
            'http' => array(
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => 20
            )
        );
        $context = stream_context_create($options);
        $responseBody = @file_get_contents($url, false, $context);
        if ($responseBody === false) {
            throw new RuntimeException('No se pudo contactar al proveedor de pagos.');
        }

        $response = json_decode($responseBody, true);
        if (!is_array($response)) {
            throw new RuntimeException('El proveedor de pagos devolvió una respuesta inválida.');
        }

        $status = isset($http_response_header[0])
            && preg_match('/\s([0-9]{3})\s/', $http_response_header[0], $matches)
            ? (int)$matches[1] : 0;
        if ($status < 200 || $status >= 300) {
            $message = isset($response['error']['message'])
                ? $response['error']['message'] : 'Error del proveedor de pagos.';
            throw new RuntimeException('Stripe: ' . $message);
        }
        return $response;
    }
}
