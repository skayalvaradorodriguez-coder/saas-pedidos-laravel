# PostgreSQL 16 con el script de inicialización copiado DENTRO de la imagen
# (así el perfil endurecido no usa ningún bind mount).
FROM postgres:16-alpine
COPY init/ /docker-entrypoint-initdb.d/
RUN sed -i 's/\r$//' /docker-entrypoint-initdb.d/*.sh && chmod 755 /docker-entrypoint-initdb.d/*.sh
