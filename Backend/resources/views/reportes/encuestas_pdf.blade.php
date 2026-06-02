<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reporte de Encuestas</title>
    <style>
        body {
            font-family: 'Courier New', Courier, monospace;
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

        p {
            font-size: 14px;
            color: #000;
        }

        ul {
            list-style-type: none;
            padding: 0;
        }

        ul li {
            background-color: #f1f1f1;
            margin: 5px 0;
            padding: 8px;
            border-radius: 3px;
            font-family: 'Courier New', Courier, monospace;
            color: #000;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background-color: #fff;
        }

        table th {
            background-color: #4CAF50;
            color: white;
        }


        table,
        th,
        td {
            border: 1px solid #000;
        }

        th,
        td {
            padding: 10px;
            text-align: left;
            font-family: 'Courier New', Courier, monospace;
            color: #000;
        }

        td {
            font-size: 12px;
            word-wrap: break-word;
            word-break: break-all;
            white-space: normal;
            /* Permite que el contenido largo se ajuste */
        }

        tr:nth-child(even) {
            background-color: #f1f1f1;
        }

        th:nth-child(2),
        td:nth-child(2) {
            width: 30%;
            /* Columna de Respuesta más pequeña */
        }

        th:nth-child(1),
        td:nth-child(1) {
            width: 30%;
            /* Ajustar la columna de Nombre */
        }

        th:nth-child(3),
        td:nth-child(3) {
            width: 40%;
            /* Ajustar la columna de Fecha */
        }

        tr:hover {
            background-color: #e1e1e1;
        }

        .summary {
            margin: 20px 0;
        }

        .summary p {
            margin: 0;
        }

        .limitColumn {
            max-width: 10px;
        }
    </style>
</head>

<body>
    <h1>Reporte de Encuestas</h1>
    <div class="summary">
        <p>Total de Encuestas: {{ count($encuestas) }}</p>
        <p>Rango de fechas: {{ $fechaInicio }} - {{ $fechaFin }}</p>
        @if ($consultor)
            <p>Consultor: {{ $consultor->name }}</p>
        @endif
    </div>



    <h2>Respuestas Detalladas</h2>
    <table>
        <thead>
            <tr>
                <th>Nombre</th>
                <th>Respuesta</th>
                <th>Fecha</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($encuestas as $encuesta)
                <tr>
                    <td>{{ $encuesta->nombre }}</td>
                    <td class="limitColumn">
                        <ul>
                            @foreach ($encuesta->respuestas as $value)
                                <li><strong>{{ $value->pregunta }}:</strong> {{ trim(str_replace('?', '', $value->respuesta)) }}</li>
                            @endforeach
                        </ul>
                    </td>
                    <td>{{ $encuesta->fecha }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>

</html>
