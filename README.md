# Printer Endpoint (CI3 + Pure PHP Fallback)

This project provides a JSON endpoint for thermal printer jobs using `mike42/escpos-php` without Composer.

## 1. Project structure

Expected structure:

```
printer_ep/
├─ CodeIgniter-3.1.13/
│  ├─ application/
│  │  ├─ config/routes.php
│  │  └─ controllers/Print_api.php
│  └─ index.php
├─ api/
│  └─ print.php
├─ escpos-php/
│  └─ src/
│     └─ Mike42/
│        └─ Escpos/
├─ index.php
└─ README.md
```

## 2. Install escpos-php manually

1. Download or clone: https://github.com/mike42/escpos-php
2. Copy repo folder into this project as `escpos-php`
3. Ensure this path exists:
   - `escpos-php/src/Mike42/Escpos/Printer.php`

## 3. Endpoints

Primary (CodeIgniter 3):

- URL: `POST /printer_ep/CodeIgniter-3.1.13/index.php/api/print`
- Route: `api/print` -> `Print_api/print_job`
- Browser tester page: `/printer_ep/CodeIgniter-3.1.13/index.php/print-tester`

Fallback (pure PHP):

- URL: `POST /api/print.php`
- Content-Type: `application/json`

### Required fields

- `connector_type`: `windows`, `file`, `network`, or `dummy`
- `printer_target`: printer share name, file path, or printer host
- `text` (string) or `lines` (array)

### Optional fields

- `port` (default `9100`, for `network`)
- `copies` (default `1`)
- `feed_lines` (default `3`)
- `cut` (default `true`)

### Sample payload

```json
{
  "connector_type": "network",
  "printer_target": "192.168.1.50",
  "port": 9100,
  "text": "ORDER #1001\nBurger x1\nTea x1",
  "copies": 1,
  "feed_lines": 3,
  "cut": true
}
```

## 4. Test with cURL (CI3)

```bash
curl -X POST http://localhost/printer_ep/CodeIgniter-3.1.13/index.php/api/print \
  -H "Content-Type: application/json" \
  -d "{\"connector_type\":\"dummy\",\"text\":\"Hello thermal printer\"}"
```

## 5. Test with cURL (pure PHP fallback)

```bash
curl -X POST http://localhost/printer_ep/api/print.php \
  -H "Content-Type: application/json" \
  -d "{\"connector_type\":\"dummy\",\"printer_target\":\"test\",\"text\":\"Hello thermal printer\"}"
```

Use `dummy` connector for testing without a real printer.
