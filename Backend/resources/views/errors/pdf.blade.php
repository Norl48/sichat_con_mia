<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Errores de Importación</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            border: 1px solid #000;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f4f4f4;
        }
        .header {
            text-align: center;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h2>Errores de Importación de Contactos</h2>
    </div>
    <table>
        <thead>
            <tr>
                <th>Fila</th>
                <th>Nombre</th>
                <th>Teléfono</th>
                <th>Grupo</th>
                <th>Errores</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($errors as $index => $error)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $error['row']['nombre'] ?? 'N/A' }}</td>
                    <td>{{ $error['row']['telefono'] ?? 'N/A' }}</td>
                    <td>{{ $error['row']['grupo'] ?? 'N/A' }}</td>
                    <td>
                        <ul>
                            @foreach ($error['errors'] as $e)
                                <li>{{ $e }}</li>
                            @endforeach
                        </ul>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
