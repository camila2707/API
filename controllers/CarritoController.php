<?php

require_once __DIR__ . '/../models/Carrito.php';
require_once __DIR__ . '/../models/User.php';
require_once __DIR__ . '/../utils/Response.php';

class CarritoController
{
    private $carrito;
    private $user;

    public function __construct()
    {
        $this->carrito = new Carrito();
        $this->user = new User();
    }

    /* ============================================================
       EXTRAER TOKEN DESDE HEADERS (IGUAL QUE PRODUCTCONTROLLER)
    ============================================================ */
    private function getToken(): ?string
    {
        // Intenta obtener los headers según Apache o PHP
        $headers = function_exists('apache_request_headers')
            ? apache_request_headers()
            : [];

        $token = null;

        // Formato estándar: "Authorization: Bearer XXXXX"
        if (!empty($headers['Authorization']) &&
            preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $m)) {
            $token = $m[1];
        }

        // Segundo intento: PHP puede exponerlo como HTTP_AUTHORIZATION
        if (!$token &&
            !empty($_SERVER['HTTP_AUTHORIZATION']) &&
            preg_match('/Bearer\s(\S+)/', $_SERVER['HTTP_AUTHORIZATION'], $m)) {
            $token = $m[1];
        }

        return $token;
    }

    /* ============================================================
       VALIDAR TOKEN Y OBTENER USUARIO
    ============================================================ */
    private function getAuthUser(?string $token)
    {
        if (!$token) {
            $token = $this->getToken(); // Intentar extraer de headers
        }

        if (!$token) {
            return false;
        }

        return $this->user->findByToken($token);
    }

    /* ============================================================
       OBTENER CARRITO
    ============================================================ */
    public function obtener(?string $token): void
    {
        $u = $this->getAuthUser($token);

        if (!$u) {
            Response::json(['mensaje' => 'No autorizado'], 403);
            return;
        }

        $items = $this->carrito->obtener((int)$u['Id_users']);

        Response::json(
            $items ?: ['mensaje' => 'Carrito vacío'],
            200
        );
    }

    /* ============================================================
       AGREGAR PRODUCTO AL CARRITO
    ============================================================ */
    public function agregar(?string $token, array $data): void
    {
        $u = $this->getAuthUser($token);

        if (!$u) {
            Response::json(['mensaje' => 'No autorizado'], 403);
            return;
        }

        $ok = $this->carrito->agregar(
            (int)$u['Id_users'],
            (int)($data['Id_productos'] ?? 0),
            (int)($data['cantidad'] ?? 1),
            (float)($data['precio_unitario'] ?? 0)
        );

        $items = $this->carrito->obtener((int)$u['Id_users']);

        Response::json([
            'success' => (bool)$ok,
            'carrito' => $items
        ], $ok ? 201 : 400);
    }

    /* ============================================================
       ACTUALIZAR CANTIDAD DE ÍTEM
    ============================================================ */
    public function actualizar(?string $token, int $idDetalleCarrito, array $data): void
    {
        $u = $this->getAuthUser($token);

        if (!$u) {
            Response::json(['mensaje' => 'No autorizado'], 403);
            return;
        }

        $cantidad = (int)($data['cantidad'] ?? 1);

        $ok = $this->carrito->actualizarDetalle(
            $idDetalleCarrito,
            $cantidad
        );

        $items = $this->carrito->obtener((int)$u['Id_users']);

        Response::json([
            'success' => (bool)$ok,
            'carrito' => $items
        ], $ok ? 200 : 400);
    }

    /* ============================================================
       ELIMINAR ÍTEM DEL CARRITO
    ============================================================ */
    public function eliminar(?string $token, int $idDetalleCarrito): void
    {
        $u = $this->getAuthUser($token);

        if (!$u) {
            Response::json(['mensaje' => 'No autorizado'], 403);
            return;
        }

        $ok = $this->carrito->eliminarDetalle($idDetalleCarrito);

        $items = $this->carrito->obtener((int)$u['Id_users']);

        Response::json([
            'success' => (bool)$ok,
            'carrito' => $items
        ], $ok ? 200 : 400);
    }

    /* ============================================================
       VACIAR CARRITO
    ============================================================ */
    public function vaciar(?string $token): void
    {
        $u = $this->getAuthUser($token);

        if (!$u) {
            Response::json(['mensaje' => 'No autorizado'], 403);
            return;
        }

        $ok = $this->carrito->vaciar((int)$u['Id_users']);

        Response::json([
            'success' => (bool)$ok,
            'carrito' => []
        ], $ok ? 200 : 400);
    }
}

?>
