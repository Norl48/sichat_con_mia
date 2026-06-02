<!DOCTYPE html>
<html>
<head>
    <title>Reporte de Conversaciones</title>
</head>
<body>
    <h1>Conversación del consultor {{ $consultor->name }} </h1>
    <h1> Contacto {{ $contacto->name }}</h1>
    <table>
        <thead>
            <tr>
                <th>Fecha y Hora</th>
                <th>Mensaje contacto</th>
                <th>Mensaje consultor</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($conversaciones as $conversacion)
                @foreach ($conversacion->messages as $mensaje)
                    <tr>
                        <td>{{ $mensaje->created_at }}</td>
                        @if ($mensaje->is_message_by_contact)
                            <td>{{ $mensaje->value }}</td>
                            <td></td>
                        @else
                            <td></td>
                            <td>{{ $mensaje->value }}</td>
                        @endif
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</body>
</html>
