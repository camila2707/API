<?php
// Importa el modelo Compra, encargado de registrar compras y sus detalles en la base de datos.
require_once __DIR__ . '/../models/Compra.php';

// Importa el modelo Carrito, que permite obtener, vaciar y manipular los ítems del carrito del usuario.
require_once __DIR__ . '/../models/Carrito.php';

// Importa el modelo User, necesario para validar el token del usuario y obtener sus datos.
require_once __DIR__ . '/../models/User.php';

// Importa el modelo Ticket, usado para almacenar los tickets generados
// y asociarlos a una compra dentro de la base de datos.
require_once __DIR__ . '/../models/Ticket.php';

// Clase utilitaria para enviar respuestas JSON homogéneas al frontend.
require_once __DIR__ . '/../utils/Response.php';

// Librería externa FPDF para crear PDFs.
require_once __DIR__ . '/../fpdf/fpdf.php';

// Controlador encargado de finalizar compras, generar tickets y vaciar el carrito.
class CompraController {

    // Método principal llamado desde el endpoint de finalizar compra.
   public function finalizarCompra()
{
    // Obtener token de los headers
    $headers = array_change_key_case(getallheaders(), CASE_LOWER);

    $token = isset($headers['authorization'])
        ? str_replace('Bearer ', '', $headers['authorization'])
        : null;

    if (!$token) {
        return Response::json(["error" => "Token no enviado"], 401);
    }

    // Buscar usuario por token
    $userModel = new User();
    $usuario = $userModel->findByToken($token);

    if (!$usuario) {
        return Response::json(["error" => "Token inválido"], 401);
    }

    // Obtener carrito
    $carritoModel = new Carrito();
    $carrito = $carritoModel->obtener($usuario['Id_users']);

    if (!$carrito || empty($carrito)) {
        return Response::json(["error" => "El carrito está vacío"], 400);
    }

    // Calcular total
    $total = 0;
    foreach ($carrito as $item) {
        $precio = isset($item['Precio']) ? (float)$item['Precio'] : (float)$item['precio_unitario'];
        $cantidad = (int)$item['cantidad'];
        $total += $precio * $cantidad;
    }

    // Crear compra
    $compraModel = new Compra();
    $idCompra = $compraModel->crear($usuario['Id_users'], $total);

    // Guardar detalles
    foreach ($carrito as $item) {
        $precio = isset($item['Precio']) ? (float)$item['Precio'] : (float)$item['precio_unitario'];
        $cantidad   = (int)$item['cantidad'];
        $idProducto = (int)$item['id_producto'];

        $compraModel->agregarProducto($idCompra, $idProducto, $cantidad, $precio);
    }

    // Crear número de ticket
    $nroTicket = "TCK-" . date("Y") . "-" . str_pad($idCompra, 6, "0", STR_PAD_LEFT);

    // Generar carpeta
    $rutaCarpeta = __DIR__ . "/../public/tickets";
    if (!file_exists($rutaCarpeta)) {
        mkdir($rutaCarpeta, 0777, true);
    }

    $rutaPDF = $rutaCarpeta . "/ticket_" . $nroTicket . ".pdf";
    $pdfUrl = "/api_proyecto/public/tickets/ticket_" . $nroTicket . ".pdf";

    // PDF
    $this->generarPDFTicket($rutaPDF, $nroTicket, $carrito, $total);

    // Guardar ticket
    $ticketModel = new Ticket();
    $ticketModel->crear($idCompra, $nroTicket, $rutaPDF);

    // Vaciar carrito -- FIX
    $carritoModel->vaciar($usuario['Id_users']);

    return Response::json([
        "mensaje"       => "Compra finalizada correctamente",
        "id_compra"     => $idCompra,
        "numero_ticket" => $nroTicket,
        "pdf_url"       => $pdfUrl
    ]);
}


    public function listarCompras(?string $token)
{
    if (!$token) {
        return Response::json(["error" => "Token no enviado"], 401);
    }

    $userModel = new User();
    $usuario = $userModel->findByToken($token);

    if (!$usuario) {
        return Response::json(["error" => "Token inválido"], 401);
    }

    $compraModel = new Compra();

    // Obtener compras del usuario
    $compras = $compraModel->obtenerPorUsuario((int)$usuario['Id_users']);

    return Response::json($compras);
}


    // Método privado que crea el PDF real del ticket usando FPDF.
    private function generarPDFTicket(string $rutaPDF, string $nroTicket, array $items, float $total)
    {
        // Crea un nuevo archivo PDF en blanco.
        $pdf = new FPDF();

        // Añade una página al documento.
        $pdf->AddPage();

        // Encabezado del ticket.
        $pdf->SetFont('Arial', 'B', 16);
        $pdf->Cell(0, 10, "TICKET DE COMPRA", 0, 1, 'C');

        // Muestra el número del ticket.
        $pdf->SetFont('Arial', '', 12);
        $pdf->Cell(0, 10, "Numero de Ticket: $nroTicket", 0, 1);
        $pdf->Ln(5);

        // Encabezados de tabla de productos.
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(80, 8, "Producto", 1);
        $pdf->Cell(30, 8, "Precio", 1);
        $pdf->Cell(30, 8, "Cantidad", 1);
        $pdf->Cell(40, 8, "Subtotal", 1);
        $pdf->Ln();

        // Cuerpo de la tabla.
        $pdf->SetFont('Arial', '', 12);

        foreach ($items as $item) {

            $precio = isset($item['Precio']) ? (float)$item['Precio'] : (float)$item['precio_unitario'];
            $cantidad = (int)$item['cantidad'];
            $subtotal = $precio * $cantidad;

            // Imprime la fila de cada producto.
            $pdf->Cell(80, 8, $item['Nombre'], 1);
            $pdf->Cell(30, 8, "$" . number_format($precio, 2), 1);
            $pdf->Cell(30, 8, $cantidad, 1);
            $pdf->Cell(40, 8, "$" . number_format($subtotal, 2), 1);
            $pdf->Ln();
        }

        $pdf->Ln(5);

        // Total final del ticket.
        $pdf->SetFont('Arial', 'B', 12);
        $pdf->Cell(0, 10, "TOTAL: $" . number_format($total, 2), 0, 1, 'R');

        // Guarda el archivo PDF en la ruta indicada.
        $pdf->Output('F', $rutaPDF);
    }
}
?>
