<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Documentación de la API · SaaS Pedidos</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui.css">
</head>
<body>
<div id="swagger"></div>
<script src="https://cdn.jsdelivr.net/npm/swagger-ui-dist@5/swagger-ui-bundle.js"></script>
<script>
    SwaggerUIBundle({ url: '{{ asset('openapi.yaml') }}', dom_id: '#swagger', persistAuthorization: true });
</script>
</body>
</html>
