-- Se ejecuta solo al crear el volumen de PostgreSQL por primera vez.
--
-- 1) Usuario de la aplicación SIN privilegios de superusuario.
--    Importante para la Row Level Security: PostgreSQL ignora las políticas RLS
--    para los superusuarios, así que Laravel NO debe conectarse como "saas".
CREATE ROLE saas_app LOGIN PASSWORD 'saas_app_secret' NOSUPERUSER NOCREATEDB NOCREATEROLE;

-- 2) La base de la demo pasa a ser de saas_app (así puede crear tablas en el esquema public).
ALTER DATABASE saas_pedidos OWNER TO saas_app;

-- 3) Base separada para las pruebas automáticas (php artisan test).
CREATE DATABASE saas_pedidos_test OWNER saas_app;
