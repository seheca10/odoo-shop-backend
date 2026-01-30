<?php

namespace App\Services;

use Ripcord\Ripcord;
use Illuminate\Support\Facades\Log;

class OdooService
{
    protected $url;
    protected $db;
    protected $username;
    protected $password;
    protected $uid;
    protected $models;
    protected $companyId = null;

    public function __construct()
    {
        $this->url = config('services.odoo.url');
        $this->db = config('services.odoo.db');
        $this->username = config('services.odoo.username');
        $this->password = config('services.odoo.password');
    }

    public function connect()
    {
        try {
            $common = Ripcord::client("{$this->url}/xmlrpc/2/common");
            $this->uid = $common->authenticate(
                $this->db,
                $this->username,
                $this->password,
                []
            );

            if (!$this->uid) {
                throw new \Exception("Credenciales de Odoo incorrectas. UID nulo.");
            }

            $this->models = Ripcord::client("{$this->url}/xmlrpc/2/object");
            return $this->uid;

        } catch (\Exception $e) {
            Log::error("Odoo Connection Error: " . $e->getMessage());
            throw $e;
        }
    }

    public function setCompanyId(int $id)
    {
        $this->companyId = $id;
        return $this;
    }

    public function getTestProducts()
    {
        if (!$this->uid) $this->connect();

        $context = [];
        if ($this->companyId) {
            $context['allowed_company_ids'] = [$this->companyId];
            $context['company_id'] = $this->companyId;
        }

        $excludedProducts = [
            'Asesoría en tramites de extranjería',
            'Venta de Activo fijo',
        ];

        $products = $this->models->execute_kw(
            $this->db,
            $this->uid,
            $this->password,
            'product.product',
            'search_read',
            [
                [
                    ['active', '=', true],
                    ['company_id', '=', $this->companyId],
                    ['list_price', '>', 0],
                    ['name', 'not in', $excludedProducts],
                    ['qty_available', '>', 0]
                ]
            ],
            [
                'fields' => ['id', 'name', 'list_price', 'company_id', 'active', 'categ_id', 'qty_available', 'image_512'],
                'order' => 'name asc',
                'context' => $context
            ]
        );

        // Transformar la imagen a URL base64 para el frontend
        return array_map(function($product) {
            if (!empty($product['image_512'])) {
                $product['image_url'] = 'data:image/png;base64,' . $product['image_512'];
            } else {
                $product['image_url'] = null;
            }
            return $product;
        }, $products);
    }

    public function getCompanies()
    {
        if (!$this->uid) $this->connect();

        return $this->models->execute_kw(
            $this->db, $this->uid, $this->password,
            'res.company',
            'search_read',
            [[]],
            ['fields' => ['id', 'name']]
        );
    }

    public function createInvoice(int $partnerId, array $lines)
    {
        if (!$this->uid) $this->connect();

        $invoiceLines = [];
        foreach ($lines as $line) {
            $invoiceLines[] = [0, 0, [
                'product_id' => $line['product_id'],
                'quantity'   => $line['qty'],
                'price_unit' => $line['price'],
            ]];
        }

        $context = [];
        if ($this->companyId) {
            $context['allowed_company_ids'] = [$this->companyId];
            $context['default_company_id'] = $this->companyId;
        }

        $invoiceId = $this->models->execute_kw(
            $this->db,
            $this->uid,
            $this->password,
            'account.move',
            'create',
            [[
                'partner_id' => $partnerId,
                'move_type'  => 'out_invoice',
                'invoice_date' => now()->format('Y-m-d'),
                'invoice_line_ids' => $invoiceLines,
            ]],
            ['context' => $context]
        );

        return $invoiceId;
    }

/*     public function searchPartners(string $keyword, int $limit = 10)
    {
        if (!$this->uid) $this->connect();

        $context = [];
        if ($this->companyId) {
            $context['allowed_company_ids'] = [$this->companyId];
            $context['company_id'] = $this->companyId;
        }

        $domain = [
            ['active', '=', true],
            '|', '|',
            ['name', 'ilike', $keyword],
            ['email', 'ilike', $keyword],
            ['vat', 'ilike', $keyword],
        ];

        $partners = $this->models->execute_kw(
            $this->db,
            $this->uid,
            $this->password,
            'res.partner',
            'search_read',
            [$domain],
            [
                'fields' => ['id', 'name', 'vat', 'email', 'phone', 'street', 'city'],
                'limit' => $limit,
                'context' => $context
            ]
        );

        if(!empty($partners)){
            return $partners;            
        } else {
            return response()->json([
                'status' => 'error',
                'message' => "Cliente '$keyword' no encontrado en en sistema."
            ], 404);
        }
    } */

    public function searchPartners(string $keyword, int $limit = 10): array
    {
        if (!$this->uid) {
            $this->connect();
        }

        if (trim($keyword) === '') {
            throw new \InvalidArgumentException('Debe ingresar un criterio de búsqueda.');
        }

        $context = [];
        if ($this->companyId) {
            $context['allowed_company_ids'] = [$this->companyId];
            $context['company_id'] = $this->companyId;
        }

        $domain = [
            ['active', '=', true],
            '|', '|',
            ['name', 'ilike', $keyword],
            ['email', 'ilike', $keyword],
            ['vat', 'ilike', $keyword],
        ];

        return $this->models->execute_kw(
            $this->db,
            $this->uid,
            $this->password,
            'res.partner',
            'search_read',
            [$domain],
            [
                'fields' => ['id', 'name', 'vat', 'email', 'phone', 'street', 'city', 'x_studio_da_de_entrega'],
                'limit' => $limit,
                'context' => $context
            ]
        );
    }

    public function createQuotation(int $partnerId, array $lines)
    {
        if (!$this->uid) $this->connect();

        $orderLines = [];
        foreach ($lines as $line) {
            $priceUnit = isset($line['price']) ? (float)$line['price'] : 0.0;

            $orderLines[] = [0, 0, [
                'product_id'      => (int)$line['product_id'],
                'product_uom_qty' => (float)$line['qty'],
                'price_unit'      => $priceUnit,
            ]];
        }

        $context = [];
        if ($this->companyId) {
            $context['allowed_company_ids'] = [$this->companyId];
            $context['default_company_id'] = $this->companyId;
        }

        $orderId = $this->models->execute_kw(
            $this->db,
            $this->uid,
            $this->password,
            'sale.order',
            'create',
            [[
                'partner_id' => $partnerId,
                'order_line' => $orderLines,
            ]],
            ['context' => $context]
        );

        return $orderId;
    }

    public function getOrderName($orderId)
    {
        $result = $this->models->execute_kw(
            $this->db, $this->uid, $this->password,
            'sale.order',
            'read',
            [$orderId],
            ['fields' => ['name']]
        );

        return $result[0]['name'] ?? 'Desconocido';
    }
}