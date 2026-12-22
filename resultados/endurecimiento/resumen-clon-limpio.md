Verificacion en el equipo **SKAY** (usuario USER), 2026-12-22 15:18

| N.° | Criterio | Cumple | Evidencia |
|---|---|---|---|
| 1 | Estructura declarativa y secretos | Sí | services/networks/volumes/env_file; .env fuera de Git; sin credenciales en el codigo |
| 2 | Despliegue limpio reproducible | Sí | up --build OK; servicios healthy: si |
| 3 | Multi-stage build optimizado | Sí | 6 etapas FROM; sin PHPUnit ni Composer en la imagen final; 981 MB -> 207 MB (reduccion del 78.9 %) |
| 4 | Ejecucion sin usuario root | Sí | api y worker corren como appuser (uid 1000); codigo de solo lectura |
| 5 | Red aislada y cierre de puertos | Sí | 5432/5434/6379 cerrados desde el host; api conecta a db y redis por DNS interno |
| 6 | Persistencia con volumenes nombrados | Sí | conteos antes=2|2413|6111|2263 despues=2|2413|6111|2263 |
| 7 | Healthchecks y orden de arranque | Sí | db (pg_isready), redis (redis-cli ping) y api (/api/health) healthy; api y worker esperan service_healthy |
| 8 | Reinicio automatico (resiliencia) | Sí | recuperados: api 6.2s, worker 6.3s, db 3.1s |
| 9 | Flujo E2E y diagnostico en vivo | Sí | POST /pedidos 201, PUT /estado 200/200, factura del job 200 |
