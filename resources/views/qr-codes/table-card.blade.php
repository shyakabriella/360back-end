<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">

    <title>Table {{ $tableCode }} - QR Card</title>

    <style>
        @page {
            size: A5 portrait;
            margin: 10mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            background: #f5f5f5;
            font-family: Arial, sans-serif;
            color: #16334e;
            margin: 0;
            padding: 20px;
        }

        .card {
            max-width: 420px;
            margin: auto;
            background: white;
            border: 2px solid #16334e;
            border-radius: 16px;
            padding: 24px;
            text-align: center;
        }

        .hotel {
            font-size: 26px;
            font-weight: bold;
        }

        .outlet {
            font-size: 16px;
            margin: 10px 0 20px;
        }

        .table-code {
            font-size: 38px;
            font-weight: bold;
            margin: 15px 0;
        }

        .qr img {
            width: 100%;
            max-width: 270px;
            height: auto;
        }

        .features {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin: 20px 0;
        }

        .feature {
            border: 1px solid #dddddd;
            border-radius: 8px;
            padding: 12px;
            font-size: 14px;
        }

        .footer {
            margin-top: 20px;
            color: #666666;
            font-size: 12px;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }

            .card {
                break-inside: avoid;
                max-width: none;
            }
        }
    </style>
</head>

<body>

<div class="card">

    <div class="hotel">{{ $hotelName }}</div>

    <div class="outlet">{{ $outletName }}</div>

    <hr>

    <p>YOUR TABLE</p>

    <div class="table-code">{{ $tableCode }}</div>

    <div class="qr">
        <img
            src="data:image/svg+xml;base64,{{ $qrImage }}"
            alt="Scan table QR code"
        >
    </div>

    <h2>Scan for Service</h2>

    <p>Use your smartphone camera to access our services.</p>

    <div class="features">
        <div class="feature">Call Waiter</div>
        <div class="feature">Make Order</div>
        <div class="feature">To Pay</div>
        <div class="feature">Cancel</div>
    </div>

    <hr>

    <div class="footer">
        Powered by ASHBHUB IRP
    </div>

</div>

</body>
</html>
