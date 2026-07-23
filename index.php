<?php

header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Thermal Printer Endpoint</title>
    <style>
        body {
            margin: 0;
            font-family: Verdana, Geneva, Tahoma, sans-serif;
            background: #f4f7fb;
            color: #1f2a44;
        }

        .wrap {
            max-width: 900px;
            margin: 40px auto;
            padding: 24px;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
        }

        h1 {
            margin-top: 0;
            color: #0d3b66;
        }

        pre {
            background: #0d1b2a;
            color: #e0e1dd;
            padding: 16px;
            border-radius: 8px;
            overflow: auto;
        }

        code {
            font-family: Consolas, Monaco, monospace;
        }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Thermal Printer JSON Endpoint</h1>
    <p>Send a <strong>POST</strong> request to <code>/api/print.php</code>.</p>

    <h2>Example JSON</h2>
<pre><code>{
  "connector_type": "network",
  "printer_target": "192.168.1.50",
  "port": 9100,
  "text": "ORDER #1001\\nBurger x1\\nTea x1",
  "copies": 1,
  "feed_lines": 3,
  "cut": true
}</code></pre>

    <p>
        Place the escpos-php source folder at:
        <code>/escpos-php/src/Mike42/Escpos</code>
    </p>
</div>
</body>
</html>
