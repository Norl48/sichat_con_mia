<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Campaña</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f9f9f9;
            color: #333;
        }

        h1 {
            font-size: 24px;
            color: #4CAF50;
            border-bottom: 2px solid #4CAF50;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }

        h2 {
            font-size: 20px;
            color: #333;
            margin-bottom: 10px;
        }

        h3 {
            font-size: 18px;
            color: #555;
        }

        .summary {
            background-color: #e8f5e9;
            padding: 15px;
            border: 1px solid #c8e6c9;
            margin-bottom: 20px;
        }

        .summary p {
            margin: 5px 0;
            font-size: 16px;
        }

        ul {
            list-style: none;
            padding: 0;
            margin: 0 0 20px 0;
        }

        ul li {
            background-color: #f1f1f1;
            padding: 10px;
            margin-bottom: 5px;
            border-radius: 5px;
            font-size: 14px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background-color: #fff;
            font-size: 14px;
        }

        table th, table td {
            padding: 12px;
            text-align: left;
            border: 1px solid #ddd;
        }

        table th {
            background-color: #4CAF50;
            color: white;
        }

        table tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        table tr:hover {
            background-color: #f1f1f1;
        }
    </style>
</head>

<body>
    <h1>Reporte de la Campaña: {{ $campaign->name }}</h1>

    <div class="summary">
        <p><strong>Total de Mensajes:</strong> {{ $totalMessages }}</p>
        @if (array_sum($radioResponsesCount) > 0)
            <p><strong>Total de Respuestas:</strong> {{ array_sum($radioResponsesCount) }}</p>
        @endif
    </div>

    {{-- @if (array_sum($radioResponsesCount) > 0)
        <h2>Conteo de Respuestas</h2>
        <ul>
            @foreach ($radioResponsesCount as $response => $count)
                <li>{{ $response }}: {{ $count }} {{ $count === 1 ? 'vez' : 'veces' }}</li>
            @endforeach
        </ul>
    @endif --}}

    <h2>Mensajes</h2>
    <table>
        <thead>
            <tr>
                <th>Nombre</th>
                <th>Teléfono</th>
                <th>Estado</th>
                <th>Enviado a las</th>
                @if (array_sum($radioResponsesCount) > 0)
                    <th>Respuesta</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($messages as $message)
                <tr>
                    <td>{{ $message['name'] }}</td>
                    <td>{{ $message['phone'] }}</td>
                    <td>{{ $message['status'] }}</td>
                    <td>{{ $message['sent_at'] }}</td>
                    @if (array_sum($radioResponsesCount) > 0)
                        <td>{{ $message['respuesta'] ?? 'Sin respuesta' }}</td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</body>

</html>
