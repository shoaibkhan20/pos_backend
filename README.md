# POS System API

A Laravel-based backend REST API for a Point of Sale (POS) system — handles products, inventory, orders, customers, and payments.

## What this is

This repo is the **backend only**. It exposes a REST API that a POS frontend (web, desktop, or mobile) can call to manage sales, stock, and customers.

## Requirements

- PHP >= 8.2
- Composer
- MySQL (or your configured database)
- Node.js (only if you're compiling frontend assets)

## Getting Started

```bash
# 1. Clone the repo
git clone <your-repo-url>
cd <repo-folder>

# 2. Install dependencies
composer install

# 3. Set up your environment file
cp .env.example .env
php artisan key:generate

# 4. Configure your database in .env
DB_DATABASE=pos_system
DB_USERNAME=root
DB_PASSWORD=

# 5. Before migrating, add yourself as a user
# Open database/seeders/UserSeeder.php and add an entry with your
# own name, email, and password so you have a login after seeding.

# 6. Run migrations (add --seed for sample data)
php artisan migrate --seed

# 7. Start the server
php artisan serve
```

Your API will be running at `http://localhost:8000`.

## Authentication

This API uses **[Laravel Sanctum](https://laravel.com/docs/sanctum)** token-based authentication.

1. Log in to get a token:
   ```
   POST /api/login
   Body: { "email": "user@example.com", "password": "yourpassword" }
   ```
2. Use the returned token on every request after that:
   ```
   Authorization: Bearer <your-token>
   ```

> Update this section if your project uses a different auth method (e.g. Passport, JWT).

## Main API Endpoints

These are the core endpoints you'll use most. Every group below also has related routes (update, delete, search, reports, etc.) — see [Full API Reference](#full-api-reference) to see all of them.

**Auth**
| Endpoint | Description |
|---|---|
| `POST /login` | Log in and get an access token |
| `POST /logout` | Revoke the current token |
| `GET /me` | Get the logged-in user's profile |
| `POST /pin/login` | Log in with a PIN (fast cashier login) |

**Products & Catalogue**
| Endpoint | Description |
|---|---|
| `GET /products` | List all products |
| `POST /products` | Create a product |
| `GET /products/{id}` | Get a single product |
| `PATCH /products/{id}` | Update a product |
| `GET /categories` / `GET /brands` | List categories / brands |
| `GET /batches` | List product batches |

**POS (Point of Sale)**
| Endpoint | Description |
|---|---|
| `GET /pos/products` | Get products available for sale on the till |
| `POST /pos/sell` | Record a new sale |
| `GET /pos/sales` | List past sales |
| `GET /pos/invoice/{invoiceNumber}` | Look up a sale by invoice number |
| `POST /pos/returns` | Process a return |

**Customers & Suppliers**
| Endpoint | Description |
|---|---|
| `GET /customers` | List customers |
| `POST /customers` | Add a customer |
| `POST /customer/{customerId}/pay-dues` | Record a customer paying off dues |
| `GET /suppliers` | List suppliers |
| `GET /supplier-payments` | List supplier payments |

**Purchases & Inventory**
| Endpoint | Description |
|---|---|
| `POST /purchases` | Record a new purchase |
| `POST /purchases/{id}/receive` | Receive stock against a purchase |
| `GET /inventory-report` | Current stock levels |
| `POST /stock-check/flag` | Flag an item for a stock check |

**Reports**
| Endpoint | Description |
|---|---|
| `GET /reports/sales` | Sales report |
| `GET /reports/stock` | Stock report |
| `GET /reports/purchases` | Purchases report |
| `GET /reports/expenses` | Expenses report |
| `GET /reports/salesman/{id}` | Sales report for a specific salesman |

**Users, Roles & Permissions**
| Endpoint | Description |
|---|---|
| `GET /users` | List users |
| `POST /roles` | Create a role with permissions |
| `GET /roles` | List roles and their permissions |

All routes above except `/login`, `/verify-otp`, and `/forgot-password` require the `Authorization: Bearer <token>` header.

## Example Request

```bash
curl -X POST http://localhost:8000/api/pos/sell \
  -H "Authorization: Bearer <your-token>" \
  -H "Content-Type: application/json" \
  -d '{
        "customer_id": 1,
        "items": [
          { "product_id": 5, "quantity": 2 }
        ]
      }'
```

## Running Tests

```bash
php artisan test
```

## Full API Reference

For a complete, always-current list of routes, run:

```bash
php artisan route:list --path=api
```

## Support

If something doesn't work as expected, open an issue in this repo with the request you made and the error you got.

## License

This project is open-sourced under the [MIT license](https://opensource.org/licenses/MIT).
