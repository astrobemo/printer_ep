<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print API Tester</title>
    <style>
        body {
            margin: 0;
            background: #eef2f7;
            font-family: Tahoma, Arial, sans-serif;
            color: #1f2937;
        }

        .container {
            max-width: 900px;
            margin: 28px auto;
            background: #ffffff;
            border-radius: 10px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            padding: 22px;
        }

        h1 {
            margin: 0 0 10px;
            color: #0f4c81;
            font-size: 24px;
        }

        p {
            margin: 8px 0 18px;
        }

        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .field-full {
            grid-column: 1 / -1;
        }

        label {
            font-size: 13px;
            font-weight: 700;
            color: #374151;
        }

        input,
        select,
        textarea {
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 10px;
            font-size: 14px;
            background: #fff;
            color: #111827;
        }

        textarea {
            min-height: 180px;
            resize: vertical;
            font-family: Consolas, Monaco, monospace;
        }

        .check-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
        }

        .actions {
            margin-top: 14px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        button {
            border: 0;
            border-radius: 8px;
            padding: 10px 14px;
            background: #0f4c81;
            color: white;
            cursor: pointer;
            font-weight: 700;
        }

        button.secondary {
            background: #64748b;
        }

        pre {
            margin-top: 16px;
            background: #0b1220;
            color: #d1d5db;
            border-radius: 8px;
            padding: 12px;
            overflow: auto;
            min-height: 80px;
        }

        .note {
            font-size: 12px;
            color: #475569;
        }

        .layout-block {
            margin-top: 18px;
            border-top: 1px solid #e2e8f0;
            padding-top: 14px;
        }

        .layout-title {
            margin: 0;
            font-size: 16px;
            color: #0f4c81;
        }

        .layout-note {
            margin: 6px 0 10px;
            font-size: 12px;
            color: #64748b;
        }

        .preview-frame {
            width: 100%;
            min-height: 640px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
        }

        .image-preview-wrap {
            margin-top: 14px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 12px;
            background: #f8fafc;
        }

        .image-preview-title {
            margin: 0 0 6px;
            font-size: 14px;
            color: #0f4c81;
        }

        .image-preview-note {
            margin: 0 0 10px;
            font-size: 12px;
            color: #64748b;
        }

        .generated-image-preview {
            width: 100%;
            display: block;
            border-radius: 6px;
            border: 1px solid #cbd5e1;
            background: #fff;
        }

        .generated-image-empty {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 180px;
            border-radius: 6px;
            border: 1px dashed #cbd5e1;
            color: #64748b;
            font-size: 13px;
            background: #fff;
        }

        @media (max-width: 760px) {
            .grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <h1>CI3 Print API Tester</h1>
    <p>Use this page to send JSON data to the thermal printer endpoint.</p>

    <div class="grid">
        <div class="field">
            <label for="connector_type">Connector Type</label>
            <select id="connector_type">
                <option value="dummy">dummy</option>
                <option value="network">network</option>
                <option value="windows">windows</option>
                <option value="file">file</option>
            </select>
        </div>

        <div class="field">
            <label for="printer_target">Printer Target</label>
            <input id="printer_target" type="text" placeholder="e.g. 192.168.1.50 or \\\\PC\\Printer" value="">
        </div>

        <div class="field">
            <label for="port">Port (network)</label>
            <input id="port" type="number" value="9100" min="1">
        </div>

        <div class="field">
            <label for="copies">Copies</label>
            <input id="copies" type="number" value="1" min="1">
        </div>

        <div class="field">
            <label for="feed_lines">Feed Lines</label>
            <input id="feed_lines" type="number" value="3" min="0">
        </div>

        <div class="field">
            <label for="image_mode">Image Mode</label>
            <select id="image_mode">
                <option value="bitImageColumnFormat" selected>bitImageColumnFormat (others)</option>
                <option value="bitimage" selected>bitimage (recommended for older printers)</option>
                <option value="graphics">graphics (newer printers)</option>
                <option value="auto">auto (graphics then fallback)</option>
            </select>
        </div>

        <div class="field check-row">
            <input id="cut" type="checkbox" checked>
            <label for="cut">Cut Paper</label>
        </div>

        <div class="field field-full">
            <label for="text">Text</label>
            <textarea id="text">ORDER #1001
Burger x1
Tea x1</textarea>
        </div>
    </div>

    <div class="actions">
        <button id="send_btn" type="button">Send Print Job</button>
        <button id="dummy_btn" class="secondary" type="button">Quick Dummy Test</button>
    </div>

    <div class="layout-block">
        <h2 class="layout-title">Prepared Layout Preview</h2>
        <p class="layout-note">Uses dummy order data and your provided two-copy receipt layout.</p>
        <div class="actions">
            <button id="preview_layout_btn" type="button">Preview Dummy Layout</button>
            <button id="use_layout_text_btn" class="secondary" type="button">Use Dummy Items As Text</button>
            <button id="print_layout_btn" type="button">Print Dummy Layout</button>
            <button id="print_layout_image_btn" class="secondary" type="button">Print Layout As Image</button>
            <button id="print_mike42_example_btn" type="button">Print Mike42 Tux Example</button>
        </div>
        <iframe id="layout_preview" class="preview-frame" title="Prepared print layout preview"></iframe>
        <div class="image-preview-wrap">
            <h3 class="image-preview-title">Generated Image Preview</h3>
            <p class="image-preview-note">This shows the PNG captured from the HTML layout before it is sent to the printer.</p>
            <img id="generated_image_preview" class="generated-image-preview" alt="Generated print layout image preview" hidden>
            <div id="generated_image_empty" class="generated-image-empty">No generated image yet. Click Print Layout As Image to capture one.</div>
        </div>
    </div>

    <p class="note">Endpoint: api/print (relative to current CI3 URL)</p>

    <button id="dummy_gudang_queue_btn" class="secondary" type="button" onclick="dummyGudangQueue()">Test Gudang Queue Endpoint</button>

    <pre id="result">Ready.</pre>
</div>

<script>
window.html2canvasCdn = 'https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js';
</script>
<script src="https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js"></script>
<script>
(function () {
    var endpoint = "api/print";
    // var mike42ExampleImageUrl = "/printer_ep/escpos-php/example/resources/tux.png"; 
    var mike42ExampleImageUrl = "/printer_ep/escpos-php/example/resources/ss_test.png"; 

    function byId(id) {
        return document.getElementById(id);
    }

    function setResult(text) {
        byId('result').textContent = text;
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function encodeOrder(id) {
        var numeric = String(id || '').replace(/\D/g, '');
        if (!numeric) {
            numeric = '0';
        }
        return numeric;
    }

    function buildDummyOrder() {
        return {
            id: 123,
            queue_number: 27,
            queue_number_display: 'Q-027',
            tanggal: new Date().toISOString(),
            qr_payload: 'ORDER-123-Q027',
            items: [
                { name: 'Shirt Oxford', warna: 'Navy', qty: 2 },
                { name: 'Chino Pants', warna: 'Khaki', qty: 1 },
                { name: 'Polo Basic', warna: 'White', qty: 3 }
            ]
        };
    }

    function buildPreparedPrintHtml(order, options) {
        options = options || {};
        var includeQrImage = options.includeQrImage !== false;
        var queueNum = String(order.queue_number || 0).padStart(3, '0');
        var queueNumberDisplay = order && order.queue_number_display
            ? String(order.queue_number_display)
            : ('Q-' + queueNum);
        var printDate = new Date().toLocaleString('id-ID');
        var tanggalOrder = order ? new Date(order.tanggal).toLocaleDateString('id-ID') : '';
        var qrPayload = order && order.qr_payload
            ? String(order.qr_payload)
            : String(encodeOrder(order && order.id ? order.id : ''));
        var qrImageUrl = order && order.qr_image_url
            ? String(order.qr_image_url)
            : ('https://api.qrserver.com/v1/create-qr-code/?size=160x160&margin=0&data=' + encodeURIComponent(qrPayload));

        var rowsHtml = (Array.isArray(order.items) && order.items.length)
            ? order.items.map(function (item) {
                var itemName = escapeHtml(item.name || '-');
                var itemWarna = item.warna ? escapeHtml(item.warna) : '-';
                var qty = parseInt(item.qty || 0, 10) || 0;
                return '<tr>' +
                    '<td>' + itemName + ' ' + itemWarna + '</td>' +
                    '<td style="text-align:center; width:56px;">' + qty + '</td>' +
                '</tr>';
            }).join('')
            : '<tr><td colspan="2" style="text-align:center; color:#666;">Detail barang belum tersedia</td></tr>';

        var codeString = encodeOrder(order.id) || String(order && order.id ? order.id : '');

        function renderCopy(copyNo, copyLabel, addPageBreak) {
            var qrRow = '';
            if (copyNo === 2) {
                qrRow = '<div class="qr-wrap">' +
                    (includeQrImage ? '<img src="' + qrImageUrl + '" alt="QR Order" class="qr-image">' : '') +
                    '<span class="qr-text">' + codeString.padStart(6, '0') + '</span>' +
                '</div>';
            }
            return '<div class="receipt-copy' + (addPageBreak ? ' page-break' : '') + '">' +
                '<div class="copy-badge">' + copyNo + '</div>' +
                '<div class="copy-type">' + copyLabel + '</div>' +
                '<div class="order-top-row">' +
                    '<div class="queue-number">' + escapeHtml(queueNumberDisplay) + '</div>' +
                    '<div class="order-date"><strong>Tanggal Order:</strong> <br>' + escapeHtml(tanggalOrder) + '</div>' +
                '</div>' +
                qrRow +
                '<div class="divider"></div>' +
                '<table class="item-table">' +
                    '<thead>' +
                        '<tr>' +
                            '<th>Barang</th>' +
                            '<th style="text-align:center; width:56px;">Qty</th>' +
                        '</tr>' +
                    '</thead>' +
                    '<tbody>' + rowsHtml + '</tbody>' +
                '</table>' +
                (copyNo === 1 ? '<small class="note">Segera infokan jika barang habis/tidak tersedia</small>' : '') +
            '</div>';
        }

        return '<!DOCTYPE html>' +
            '<html>' +
            '<head>' +
                '<meta charset="UTF-8">' +
                '<title>Daftar Barang Disiapkan</title>' +
                '<style>' +
                    'body { font-family: Arial, sans-serif; margin: 0; padding: 14px; color: #111; }' +
                    '.receipt-copy { position: relative; max-width: 340px; margin: 0 auto; text-align: center; }' +
                    '.copy-badge { position: absolute; right: 0; top: 0; width: 18px; height: 18px; line-height: 18px; border-radius: 50%; background: #222; color: #fff; font-size: 11px; font-weight: 700; }' +
                    '.copy-type { text-align: left; font-size: 9px; font-weight: 700; letter-spacing: 1px; margin-bottom: 6px; color: #444; text-transform: uppercase; }' +
                    '.order-top-row { display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; margin: 10px 0 12px; }' +
                    '.queue-number { font-size: 30px; font-weight: 700; line-height: 1; margin: 0; color: #1f2937; text-align: left; }' +
                    '.order-date { font-size: 13px; text-align: right; color: #111; white-space: nowrap; }' +
                    '.qr-wrap { margin: 8px 0 10px; text-align: center; }' +
                    '.qr-image { width: 110px; height: 110px; display: inline-block; }' +
                    '.qr-text { display: block; margin-top: 4px; font-size: 20px; color: #555; }' +
                    '.item-table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 20px; }' +
                    '.item-table th, .item-table td { border-bottom: 1px solid #ddd; padding: 5px 4px; text-align: left; }' +
                    '.item-table th { font-size: 12px; text-transform: uppercase; color: #555; }' +
                    '.divider { border-top: 1px dashed #bbb; margin: 10px 0; }' +
                    '.note { font-size: 11px; color: #555; text-align: left; margin: 8px 0 0; }' +
                    '.page-break { page-break-before: always; margin-top: 10px; }' +
                '</style>' +
            '</head>' +
            '<body>' +
                renderCopy(1, 'Gudang - ' + printDate, false) +
                renderCopy(2, 'QC - ' + printDate, true) +
            '</body>' +
            '</html>';
    }

    function buildTextFromOrder(order) {
        var header = [
            'QUEUE: ' + (order.queue_number_display || ('Q-' + String(order.queue_number || 0).padStart(3, '0'))),
            'Tanggal: ' + new Date(order.tanggal).toLocaleDateString('id-ID'),
            '------------------------'
        ];

        var itemLines = (order.items || []).map(function (item) {
            var qty = parseInt(item.qty || 0, 10) || 0;
            var warna = item.warna ? ' (' + item.warna + ')' : '';
            return qty + 'x ' + (item.name || '-') + warna;
        });

        return header.concat(itemLines).join('\n');
    }

    function renderLayoutPreview(order) {
        var frame = byId('layout_preview');
        frame.srcdoc = buildPreparedPrintHtml(order, { includeQrImage: true });
    }

    function setGeneratedImagePreview(dataUrl) {
        var image = byId('generated_image_preview');
        var empty = byId('generated_image_empty');

        if (dataUrl) {
            image.src = dataUrl;
            image.hidden = false;
            empty.hidden = true;
        } else {
            image.removeAttribute('src');
            image.hidden = true;
            empty.hidden = false;
        }
    }

    function buildPayload(forceDummy) {
        var connectorType = forceDummy ? 'dummy' : byId('connector_type').value;
        var payload = {
            connector_type: connectorType,
            text: byId('text').value,
            copies: parseInt(byId('copies').value, 10) || 1,
            feed_lines: parseInt(byId('feed_lines').value, 10) || 0,
            cut: !!byId('cut').checked
        };

        if (connectorType !== 'dummy') {
            payload.printer_target = byId('printer_target').value;
        }

        if (connectorType === 'network') {
            payload.port = parseInt(byId('port').value, 10) || 9100;
        }

        return payload;
    }

    function buildLayoutPayload(order, forceDummy) {
        var connectorType = forceDummy ? 'dummy' : byId('connector_type').value;
        var payload = {
            connector_type: connectorType,
            layout: 'prepared_order',
            order: order,
            feed_lines: parseInt(byId('feed_lines').value, 10) || 0,
            cut: !!byId('cut').checked
        };

        if (connectorType !== 'dummy') {
            payload.printer_target = byId('printer_target').value;
        }

        if (connectorType === 'network') {
            payload.port = parseInt(byId('port').value, 10) || 9100;
        }

        return payload;
    }

    function buildLayoutImagePayload(imageBase64, forceDummy) {
        var connectorType = forceDummy ? 'dummy' : byId('connector_type').value;
        var payload = {
            connector_type: connectorType,
            layout: 'layout_image',
            image_base64: imageBase64,
            image_mode: byId('image_mode').value,
            copies: parseInt(byId('copies').value, 10) || 1,
            feed_lines: parseInt(byId('feed_lines').value, 10) || 0,
            cut: !!byId('cut').checked
        };

        if (connectorType !== 'dummy') {
            payload.printer_target = byId('printer_target').value;
        }

        if (connectorType === 'network') {
            payload.port = parseInt(byId('port').value, 10) || 9100;
        }

        return payload;
    }

    function captureLayoutAsPng(order) {
        return new Promise(function (resolve, reject) {
            if (typeof window.html2canvas !== 'function') {
                reject(new Error('html2canvas failed to load. Check internet access for CDN: ' + window.html2canvasCdn));
                return;
            }

            var frame = byId('layout_preview');
            frame.srcdoc = buildPreparedPrintHtml(order, { includeQrImage: false });

            setTimeout(function () {
                try {
                    var frameDoc = frame.contentDocument || (frame.contentWindow ? frame.contentWindow.document : null);
                    if (!frameDoc || !frameDoc.body) {
                        reject(new Error('Unable to access layout preview frame.'));
                        return;
                    }

                    window.html2canvas(frameDoc.body, {
                        scale: 2,
                        useCORS: true,
                        backgroundColor: '#ffffff'
                    }).then(function (canvas) {
                        var imageBase64 = canvas.toDataURL('image/png');
                        setGeneratedImagePreview(imageBase64);
                        resolve(imageBase64);
                    }).catch(function (err) {
                        reject(err);
                    });
                } catch (e) {
                    reject(e);
                }
            }, 350);
        });
    }

    function fetchImageAsDataUrl(url) {
        return fetch(url)
            .then(function (res) {
                if (!res.ok) {
                    throw new Error('Failed to load image: HTTP ' + res.status);
                }
                return res.blob();
            })
            .then(function (blob) {
                return new Promise(function (resolve, reject) {
                    var reader = new FileReader();
                    reader.onloadend = function () {
                        resolve(reader.result);
                    };
                    reader.onerror = function () {
                        reject(new Error('Unable to convert image to base64.'));
                    };
                    reader.readAsDataURL(blob);
                });
            });
    }

    function sendPayload(payload) {
        setResult('Sending...');

        fetch(endpoint, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        })
            .then(function (res) {
                return res.text().then(function (text) {
                    return {
                        status: res.status,
                        body: text
                    };
                });
            })
            .then(function (result) {
                var pretty;
                try {
                    pretty = JSON.stringify(JSON.parse(result.body), null, 2);
                } catch (e) {
                    pretty = result.body;
                }
                setResult('HTTP ' + result.status + '\n' + pretty);
            })
            .catch(function (err) {
                setResult('Request failed: ' + err.message);
            });
    }

    

    function send(forceDummy) {
        sendPayload(buildPayload(forceDummy));
    }

    byId('send_btn').addEventListener('click', function () {
        send(false);
    });

    byId('dummy_btn').addEventListener('click', function () {
        send(true);
    });

    byId('preview_layout_btn').addEventListener('click', function () {
        renderLayoutPreview(buildDummyOrder());
        setGeneratedImagePreview(null);
    });

    byId('use_layout_text_btn').addEventListener('click', function () {
        var order = buildDummyOrder();
        byId('text').value = buildTextFromOrder(order);
        setResult('Dummy order text inserted into payload. Click Send Print Job to send it.');
    });

    byId('print_layout_btn').addEventListener('click', function () {
        var order = buildDummyOrder();
        setGeneratedImagePreview(null);
        sendPayload(buildLayoutPayload(order, false));
    });

    byId('print_layout_image_btn').addEventListener('click', function () {
        var order = buildDummyOrder();
        setResult('Rendering HTML layout to image...');
        captureLayoutAsPng(order)
            .then(function (imageBase64) {
                setResult('Layout rendered. Sending image to printer endpoint...');
                sendPayload(buildLayoutImagePayload(imageBase64, false));
            })
            .catch(function (err) {
                setResult('Image layout rendering failed: ' + err.message);
            });
    });

    byId('print_mike42_example_btn').addEventListener('click', function () {
        setResult('Loading Mike42 example image (tux.png)...');
        fetchImageAsDataUrl(mike42ExampleImageUrl)
            .then(function (imageBase64) {
                setResult('Example image loaded. Sending to printer endpoint...');
                sendPayload(buildLayoutImagePayload(imageBase64, false));
            })
            .catch(function (err) {
                setResult('Mike42 example print failed: ' + err.message);
            });
    });

    renderLayoutPreview(buildDummyOrder());
    setGeneratedImagePreview(null);
})();

function dummyGudangQueue(){
        console.log('Testing gudang queue endpoint...');
        const gudangEndpoint = "print_api/gudang_queue";
        fetch(gudangEndpoint)
            .then(function (res) {
                return res.text().then(function (text) {
                    return {
                        status: res.status,
                        body: text
                    };
                });
            })
            .then(function (result) {
                var pretty;
                try {
                    pretty = JSON.stringify(JSON.parse(result.body), null, 2);
                } catch (e) {
                    pretty = result.body;
                }
                setResult('HTTP ' + result.status + '\n' + pretty);
            })
            .catch(function (err) {
                setResult('Request failed: ' + err.message);
            });
        
    }
</script>
</body>
</html>
