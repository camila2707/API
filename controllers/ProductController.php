<?php
// Importa el modelo Product, encargado de manejar consultas y operaciones sobre productos.
require_once __DIR__ . '/../models/Product.php';

// Importa el modelo User, necesario para validar tokens y verificar roles.
require_once __DIR__ . '/../models/User.php';

// Clase utilitaria para devolver respuestas JSON uniformes al frontend.
require_once __DIR__ . '/../utils/Response.php';

// Controlador que maneja todo lo relacionado con productos:
// - listar
// - obtener por ID
// - crear
// - actualizar
// - eliminar
class ProductController
{

    // Propiedad que almacenará una instancia del modelo de productos.
    private $productModel;

    // Propiedad que almacenará el modelo de usuario para autenticar mediante token.
    private $userModel;

    // Constructor: se ejecuta al instanciar este controlador.
    public function __construct()
    {
        // Instancia el modelo Product.
        $this->productModel = new Product();

        // Instancia el modelo User.
        $this->userModel = new User();
    }

    // Método privado encargado de obtener el usuario autenticado mediante token Bearer.
    private function getAuthUser()
    {

        // Obtiene encabezados HTTP usando apache_request_headers si está disponible.
        // Si no existe, devuelve un array vacío para evitar errores.
        $headers = function_exists('apache_request_headers') ? apache_request_headers() : [];

        // Inicializa variable token como null.
        $token = null;

        // Primera búsqueda: encabezado Authorization recibido por Apache.
        // Verifica que exista y contenga un formato Bearer válido mediante expresión regular.
        if (
            !empty($headers['Authorization']) &&
            preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $m)
        ) {

            // Si coincide, extrae el token capturado en el grupo 1.
            $token = $m[1];
        }

        // Segunda búsqueda: caso donde PHP expone el header como HTTP_AUTHORIZATION.
        if (
            !$token && !empty($_SERVER['HTTP_AUTHORIZATION']) &&
            preg_match('/Bearer\s(\S+)/', $_SERVER['HTTP_AUTHORIZATION'], $m)
        ) {

            $token = $m[1];
        }

        // Si no se detectó token en ningún encabezado, retorna false.
        if (!$token) return false;

        // Retorna los datos del usuario buscado mediante el token.
        return $this->userModel->findByToken($token);
    }

    // Método privado que exige que el usuario sea administrador para continuar.
    private function requireAdmin()
    {

        // Obtiene al usuario autenticado.
        $user = $this->getAuthUser();

        // Si no hay usuario válido o su rol no es "admin",
        // se detiene el flujo y se responde error 403.
        if (!$user || $user['Rol'] !== 'admin') {
            Response::json(['mensaje' => 'No autorizado'], 403);
            exit;
        }

        // Si es admin, se devuelve el usuario para utilizarlo si es necesario.
        return $user;
    }

    // Lista todos los productos sin requerir autenticación.
    public function getAll()
    {
        $productos = $this->productModel->getAllProducts();

        return Response::json([
            "ok" => true,
            "data" => $productos
        ], 200);
    }




    // Obtiene un producto específico por su ID.
    public function getById($id)
    {

        // Obtiene el producto.
        $product = $this->productModel->getById($id);

        // Si existe, se devuelve con código 200.
        // Si no existe, se devuelve mensaje de error y código 404.
        Response::json($product ?: ['mensaje' => 'No encontrado'], $product ? 200 : 404);
    }

    // Crear un nuevo producto. Requiere rol administrador.
   public function create()
{
    // Verifica que el usuario sea administrador
    $this->requireAdmin();

    // Valores enviados vía POST
    $nombre      = $_POST['Nombre'] ?? '';
    $descripcion = $_POST['Descripcion'] ?? '';
    $precio      = $_POST['Precio'] ?? 0;
    $stock       = $_POST['Stock'] ?? 0;
    $caracteristicas = $_POST['caracteristicas'] ?? '';
    $marca       = $_POST['marca'] ?? '';
    $categoria   = $_POST['categoria'] ?? '';
    $oferta      = $_POST['oferta'] ?? 0;

    // Manejo de imagen
    $imagenNombre = 'default.jpg'; // valor por defecto
    if (isset($_FILES['Imagen']) && $_FILES['Imagen']['error'] === 0) {
        $directorio = __DIR__ . '/../public/uploads/';
        if (!is_dir($directorio)) mkdir($directorio, 0777, true);

        $imagenNombre = uniqid() . '_' . $_FILES['Imagen']['name'];
        move_uploaded_file($_FILES['Imagen']['tmp_name'], $directorio . $imagenNombre);
    }

    // Llamada al modelo
    $ok = $this->productModel->create(
        $nombre,
        $descripcion,
        $precio,
        $imagenNombre,
        $stock,
        $caracteristicas,
        $marca,
        $categoria,
        $oferta
    );

    // Devuelve respuesta JSON
    Response::json([
        "success" => $ok,
        "producto" => [
            "Nombre" => $nombre,
            "Descripcion" => $descripcion,
            "Precio" => $precio,
            "Imagen" => $imagenNombre,
            "Stock" => $stock,
            "caracteristicas" => $caracteristicas,
            "marca" => $marca,
            "categoria" => $categoria,
            "oferta" => $oferta
        ]
    ], $ok ? 201 : 500);
}


    public function update($id)
    {
        $this->requireAdmin();

        // 1. Obtener producto actual
        $productoActual = $this->productModel->getById($id);
        if (!$productoActual) {
            return Response::json(["error" => "Producto no encontrado"], 404);
        }

        // 2. FormData siempre cae en $_POST + $_FILES cuando es multipart/form-data
        $data = $_POST;

        // 3. Campos que vienen desde Angular (texto)
        $nombre      = $data['Nombre']        ?? $productoActual['Nombre'];
        $descripcion = $data['Descripcion']   ?? $productoActual['Descripcion'];
        $precio      = $data['Precio']        ?? $productoActual['Precio'];
        $stock       = $data['Stock']         ?? $productoActual['Stock'];
        $caracteristicas = $data['caracteristicas'] ?? $productoActual['caracteristicas'];
        $marca       = $data['marca']         ?? $productoActual['marca'];
        $categoria   = $data['categoria']     ?? $productoActual['categoria'];
        $oferta      = $data['oferta']        ?? $productoActual['oferta'];

        // 4. Imagen: mantener actual si no envían archivo
        $imagenNombre = $productoActual['Imagen'];

        // Si viene imagen nueva
        if (isset($_FILES['Imagen']) && $_FILES['Imagen']['error'] === 0) {

            $directorio = __DIR__ . '/../public/uploads/';
            if (!is_dir($directorio)) mkdir($directorio, 0777, true);

            $imagenNombre = uniqid() . '_' . $_FILES['Imagen']['name'];

            move_uploaded_file($_FILES['Imagen']['tmp_name'], $directorio . $imagenNombre);
        }

        // 5. Guardar cambios en DB
        $ok = $this->productModel->update(
           
            $nombre,
            $descripcion,
            $precio,
            $imagenNombre,
            $stock,
            $caracteristicas,
            $marca,
            $categoria,
            $oferta,
             $id        
        );

        return Response::json(["success" => $ok], $ok ? 200 : 500);
    }



    // Elimina un producto por su ID. Requiere ser administrador.
    public function delete($id)
    {

        // Verificar que el usuario sea admin.
        $this->requireAdmin();

        // Ejecuta el borrado en el modelo.
        $ok = $this->productModel->delete($id);

        // Devuelve el resultado.
        Response::json(["success" => $ok], $ok ? 200 : 500);
    }
}
