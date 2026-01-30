<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Services\OdooService;
use Illuminate\Http\JsonResponse;
use Exception;
use App\Mail\Quotations\SendQuotation;
use Mail;

class ProductController extends Controller
{
    public function index(OdooService $odooService)
    {
        try {
            $products = $odooService->getTestProducts(20);
            return response()->json($products);
        } catch (Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function testConnection(OdooService $odoo): JsonResponse
    {
        try {
            $odoo->connect();
            $odoo->setCompanyId(2);

            $products = $odoo->getTestProducts();

            return response()->json([
                'status' => 'success',
                'company_context' => 2,
                'data' => [
                    'database' => config('services.odoo.db'),
                    'total_products_fetched' => count($products),
                    'products' => $products
                ]
            ]);

        } catch (Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Falló la conexión a Odoo',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    public function createTestInvoice(OdooService $odoo): JsonResponse
    {
        try {
            $odoo->connect();
            $clienteId = 10;
            $productoId = 12;

            $items = [
                [
                    'product_id' => $productoId,
                    'qty' => 2,
                    'price' => 5000
                ],
            ];

            $invoiceId = $odoo->createInvoice($clienteId, $items);

            return response()->json([
                'status' => 'success',
                'message' => 'Factura Borrador creada exitosamente en Odoo',
                'invoice_id' => $invoiceId,
                'invoice_url' => config('services.odoo.url') . "/web#id={$invoiceId}&model=account.move&view_type=form"
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error al crear factura',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * BUSCAR CLIENTES (Partners) - Retorna lista completa
     */
    /* public function searchPartner(OdooService $odoo, Request $request): JsonResponse
    {
        $keyword = $request->input('keyword');

        if (empty($keyword) || strlen($keyword) < 3) {
            return response()->json([
                'status' => 'error',
                'message' => 'Por favor ingrese al menos 3 caracteres para buscar.'
            ], 400);
        }

        try {
            $odoo->setCompanyId(2);
            $partners = $odoo->searchPartners($keyword, 35);

            return response()->json([
                'status' => 'success',
                'quantity' => count($partners->data),
                'data' => $partners
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error al buscar en Odoo',
                'details' => $e->getMessage()
            ], 500);
        }
    } */

    public function searchPartner(OdooService $odoo, Request $request): JsonResponse
    {
        $keyword = trim($request->input('keyword'));

        if (strlen($keyword) < 3) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ingrese al menos 3 caracteres para buscar.'
            ], 400);
        }

        try {
            $odoo->setCompanyId(2);
            $partners = $odoo->searchPartners($keyword, 35);

            if (count($partners) === 0) {
                return response()->json([
                    'status' => 'not_found',
                    'quantity' => 0,
                    'message' => "No se encontraron resultados para '$keyword'. Puedes registrarte como nuevo cliente o intentar otra búsqueda.",
                    'data' => []
                ], 200);
            }

            return response()->json([
                'status' => 'success',
                'quantity' => count($partners),
                'data' => $partners
            ]);

        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);

        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error al buscar en Odoo'
            ], 500);
        }
    }


    /**
     * CREAR COTIZACIÓN
     * Si se envía partner_id, se usa directamente.
     * Si solo se envía client_keyword, se busca el partner (limit 1).
     */
    public function createTestQuotation(OdooService $odoo, Request $request): JsonResponse
    {
        $keyword = $request->input('client_keyword');
        $partnerId = $request->input('partner_id');
        $lines = $request->input('lines');

        if (empty($partnerId) && empty($keyword)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Falta el RUT/nombre o el partner_id'
            ], 400);
        }

        if (empty($lines) || !is_array($lines)) {
            return response()->json([
                'status' => 'error',
                'message' => 'El carrito está vacío o tiene un formato incorrecto'
            ], 400);
        }

        try {
            $odoo->connect();
            $odoo->setCompanyId(2);

            // Si no viene partner_id, buscarlo por keyword
            if (!$partnerId) {
                $partners = $odoo->searchPartners($keyword, 1);

                if (empty($partners)) {
                    return response()->json([
                        'status' => 'error',
                        'message' => "Cliente '$keyword' no encontrado en Odoo."
                    ], 404);
                }

                $partnerId = $partners[0]['id'];
                $partnerName = $partners[0]['name'];
            }

            // Crear cotización
            $orderId = $odoo->createQuotation($partnerId, $lines);
            $orderName = $odoo->getOrderName($orderId);

            return response()->json([
                'status' => 'success',
                'message' => 'Cotización creada correctamente',
                'data' => [
                    'order_id' => $orderId,
                    'order_name' => $orderName,
                    'partner_id' => $partnerId,
                    'partner_name' => $partnerName ?? null
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error en Odoo: ' . $e->getMessage()
            ], 500);
        }
    }

    public function sendQuotation(Request $request): JsonResponse
    {
        // 1. Validación
        $request->validate([
            'companyName' => 'required|string|max:255',
            'rut' => 'required|string|max:20',
            'clientName'  => 'required|string|max:255',
            'phone'       => 'required|string|max:50',
            'address'     => 'required|string|max:255',
            'company_address' => 'nullable|string|max:255',
            'commune'     => 'required|string|max:255',
            'cart' => 'required|array|min:1',
            'cart.*.product_id' => 'required|integer',
            'cart.*.qty' => 'required|integer|min:1',
            'cart.*.price'=> 'required|numeric|min:0',
            'total'       => 'required|numeric|min:0',
        ]);

        // 2. Datos
        $companyName = $request->input('companyName');
        $rut = $request->input('rut');
        $clientName = $request->input('clientName');
        $phone = $request->input('phone');
        $address = $request->input('address');
        $companyAddress = $request->input('company_address');
        $commune = $request->input('commune');
        $cartItems = $request->input('cart');
        $totalCart = $request->input('total');

        // 3. Aquí podrías guardar la cotización en BD (opcional)
        // Por ejemplo:
        // $quotation = Quotation::create([...]);

        // 4. Enviar correo (opcional)
        // Asegúrate de tener una Mailable configurada
        /* Mail::to('ventas@mundogestionspa.com')->send(new SendQuotation($companyName, $cartItems, $totalCart)); */

        // 5. Respuesta
        return response()->json([
            'status' => 'success',
            'message' => 'Cotización recibida correctamente.',
            'data' => [
                'companyName' => $companyName,
                'clientName' => $clientName,
                'phone' => $phone,
                'address' => $address,
                'company_address' => $companyAddress,
                'commune' => $commune,
                'cart' => $cartItems,
                'total' => $totalCart,
            ]
        ]);
    }
}