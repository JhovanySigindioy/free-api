<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Factura No. {{ $factura->numero_factura }}</title>
    <style>
        /* Estilos CSS básicos para el PDF */
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 10px;
            margin: 0;
            padding: 20px;
        }
        .container {
            width: 100%;
            margin: 0 auto;
            border: 1px solid #ccc;
            padding: 20px;
            box-sizing: border-box;
        }
        .header, .footer {
            text-align: center;
            margin-bottom: 20px;
            font-size: 12px;
        }
        .header h1 {
            margin: 0;
            color: #333;
            font-size: 20px;
        }
        .logo {
            max-width: 100px;
            height: auto;
            float: left;
            margin-right: 20px;
        }
        .company-info {
            float: left;
            text-align: left;
            width: calc(50% - 120px); /* Adjust based on logo width */
        }
        .invoice-info {
            float: right;
            text-align: right;
            width: 40%;
        }
        .clearfix::after {
            content: "";
            clear: both;
            display: table;
        }
        .section-title {
            background-color: #f2f2f2;
            padding: 5px 10px;
            margin-top: 20px;
            margin-bottom: 10px;
            font-weight: bold;
            border-left: 5px solid #0056b3;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        table, th, td {
            border: 1px solid #eee;
        }
        th, td {
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        .total-section {
            text-align: right;
            font-size: 14px;
            font-weight: bold;
            margin-top: 20px;
        }
        .signature-section {
            margin-top: 50px;
            text-align: center;
        }
        .signature-line {
            border-top: 1px solid #000;
            width: 200px;
            margin: 20px auto 5px auto;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header clearfix">
            @if($factura->office->logo_url)
                <img src="{{ public_path($factura->office->logo_url) }}" alt="Logo Oficina" class="logo">
            @endif
            <div class="company-info">
                <h1>{{ $factura->office->name ?? 'Nombre de la Oficina' }}</h1>
                <p>Representante: {{ $factura->office->representative_name ?? '' }}</p>
                <p>Email: {{ $factura->office->email ?? 'N/A' }}</p>
                <p>Teléfono: {{ $factura->office->phone ?? 'N/A' }}</p>
            </div>
            <div class="invoice-info">
                <h2>FACTURA DE VENTA</h2>
                <p><strong>Número:</strong> {{ $factura->numero_factura }}</p>
                <p><strong>Fecha de Emisión:</strong> {{ \Carbon\Carbon::parse($factura->fecha_emision)->isoFormat('DD MMMM YYYY') }}</p>
                <p><strong>Estado:</strong> {{ $factura->estado }}</p>
            </div>
        </div>

        <hr class="clearfix" style="margin-top: 20px; margin-bottom: 20px;">

        <div class="section-title">Datos del Cliente</div>
        <table>
            <tr>
                <td><strong>Nombre Completo:</strong></td>
                <td>{{ $factura->client->full_name ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td><strong>Identificación:</strong></td>
                <td>{{ $factura->client->identification ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td><strong>Empresa:</strong></td>
                <td>{{ $factura->client->company->name ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td><strong>Email:</strong></td>
                <td>{{ $factura->client->email ?? 'N/A' }}</td>
            </tr>
            <tr>
                <td><strong>Dirección:</strong></td>
                <td>{{ $factura->client->address ?? 'N/A' }}</td>
            </tr>
            @if($factura->client->phones->isNotEmpty())
                <tr>
                    <td><strong>Teléfonos:</strong></td>
                    <td>
                        @foreach($factura->client->phones as $phone)
                            {{ $phone->phone_number }}{{ !$loop->last ? ', ' : '' }}
                        @endforeach
                    </td>
                </tr>
            @endif
        </table>

        <div class="section-title">Detalle de la Afiliación</div>
        <table>
            <thead>
                <tr>
                    <th>Concepto</th>
                    <th>Valor</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Afiliación de Seguridad Social (Mes: {{ $monthlyAffiliation->month }}/{{ $monthlyAffiliation->year }})</td>
                    <td>${{ number_format($monthlyAffiliation->value, 2, ',', '.') }}</td>
                </tr>
                <tr>
                    <td colspan="2">
                        Descripción General: {{ $factura->descripcion_general ?? 'Sin descripción.' }}<br>
                        Observaciones de la Afiliación: {{ $monthlyAffiliation->observation ?? 'Sin observaciones.' }}
                    </td>
                </tr>
                @if($monthlyAffiliation->eps)
                    <tr><td>EPS:</td><td>{{ $monthlyAffiliation->eps->name }}</td></tr>
                @endif
                @if($monthlyAffiliation->arl)
                    <tr><td>ARL:</td><td>{{ $monthlyAffiliation->arl->name }}</td></tr>
                @endif
                @if($monthlyAffiliation->ccf)
                    <tr><td>CCF:</td><td>{{ $monthlyAffiliation->ccf->name }}</td></tr>
                @endif
                @if($monthlyAffiliation->pensionFund)
                    <tr><td>Fondo de Pensión:</td><td>{{ $monthlyAffiliation->pensionFund->name }}</td></tr>
                @endif
                @if($monthlyAffiliation->risk)
                    <tr><td>Riesgo:</td><td>{{ $monthlyAffiliation->risk }}</td></tr>
                @endif
            </tbody>
        </table>

        <div class="total-section">
            <p><strong>TOTAL A PAGAR: ${{ number_format($factura->valor_total, 2, ',', '.') }}</strong></p>
        </div>

        <div class="section-title">Información Adicional</div>
        <p>Factura generada por: {{ $factura->user->name ?? 'Usuario Desconocido' }} ({{ $factura->user->email ?? 'N/A' }})</p>
        <p>Método de Pago Afiliación: {{ $monthlyAffiliation->paymentMethod->name ?? 'N/A' }}</p>
        <p>Estado de Pago Afiliación: {{ $monthlyAffiliation->paymentStatus->status_name ?? 'N/A' }}</p>

        <div class="signature-section">
            <p class="signature-line"></p>
            <p>Firma / Sello de la Oficina</p>
            <p>{{ $factura->office->representative_name ?? 'Representante Legal' }}</p>
        </div>

        <div class="footer">
            <p>Gracias por tu confianza.</p>
            <p>Generado el {{ \Carbon\Carbon::now()->isoFormat('DD MMMM YYYY HH:mm') }}</p>
        </div>
    </div>
</body>
</html>