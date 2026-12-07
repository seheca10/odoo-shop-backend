# Odoo Shop Backend: API de integración Laravel ↔ Odoo ERP

API en Laravel que conecta una tienda o app de ventas con **Odoo ERP** mediante XML-RPC. Permite consultar productos y clientes, crear **cotizaciones** y **facturas** directamente en Odoo y enviar la cotización al cliente por correo.

Es el backend de una tienda en React (`odoo-shop-react`): los vendedores trabajan en una interfaz moderna y Odoo sigue siendo la única fuente de verdad para inventario, clientes y contabilidad.

> Estado: **prueba de concepto / MVP**. Los endpoints `*-test` validan la integración extremo a extremo.

## Qué resuelve

Muchas empresas usan Odoo como ERP, pero su interfaz no es práctica para vender en campo o en un e-commerce propio. Esta capa:

- **Expone Odoo como una API REST** limpia que cualquier frontend (web o móvil) puede consumir.
- **Evita la doble digitación**: la cotización creada en la tienda queda en Odoo como `sale.order`.
- **Soporta varias compañías** (`res.company`) dentro del mismo Odoo.

## Endpoints

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/api/products` | Prueba la conexión y lista productos (`product.product`) |
| GET | `/api/search-partners?keyword=` | Busca clientes (`res.partner`), mínimo 3 caracteres |
| POST | `/api/create-test-quotation` | Crea una cotización (`sale.order`) con líneas de producto |
| POST | `/api/send-quotation` | Envía la cotización al cliente por correo (Mailable + Blade) |
| GET | `/api/odoo-invoice-test` | Crea una factura de prueba (`account.move`) |

## Arquitectura

```
React (odoo-shop-react)  ──HTTP/JSON──▶  Laravel API  ──XML-RPC──▶  Odoo ERP
                                          │
                                          ├── OdooService        # autenticación, execute_kw, modelos Odoo
                                          ├── API/V1 Controllers # validación y respuestas JSON
                                          └── Mail/Quotations    # envío de cotizaciones
```

- `App\Services\OdooService` encapsula toda la comunicación con Odoo: autenticación con `common.authenticate` y llamadas `execute_kw` a `product.product`, `res.partner`, `sale.order`, `account.move` y `res.company`.
- Los controladores solo validan la entrada y formatean la salida, así que el servicio se puede reutilizar desde colas, comandos o webhooks.
- Las credenciales viven exclusivamente en variables de entorno.

## Stack

PHP 8.2 · Laravel 12 · Sanctum · XML-RPC (`darkaonline/ripcord`) · Mailables con Blade

## Instalación

```bash
git clone https://github.com/seheca10/odoo-shop-backend.git
cd odoo-shop-backend
composer install
cp .env.example .env && php artisan key:generate
```

Agrega en `.env` los datos de tu instancia de Odoo:

```env
ODOO_HOST=https://tu-empresa.odoo.com
ODOO_DB=tu-base-de-datos
ODOO_USERNAME=usuario@empresa.com
ODOO_PASSWORD=api-key-de-odoo
```

```bash
php artisan serve
curl http://localhost:8000/api/products
```

## Próximos pasos

- [ ] Autenticación Sanctum en todos los endpoints
- [ ] Sincronización de stock por *webhooks* o colas
- [ ] Pruebas con Odoo simulado (*mock* de XML-RPC)
- [ ] Facturación electrónica DIAN a través de Odoo

## Autor

**Sebastian Henao Cardona**, desarrollador full-stack especializado en integraciones con ERPs.
[Portafolio](https://sebastian-henao-cardona.netlify.app) · [LinkedIn](https://www.linkedin.com/in/sebastian-henao-cardona-90825217a/)

¿Necesitas conectar tu Odoo con tu tienda o app? [Escríbeme](https://wa.me/573024264291).
