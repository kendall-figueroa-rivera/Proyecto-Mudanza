-- Archivo: 00_login_aplicacion.sql
-- Modulo: Base de datos
-- Responsable: Daniel Gómez Mora
-- Descripcion: Crea (o actualiza) el login de SQL Server que usa la aplicacion
--              PHP (config/database.php). Es el PRIMER script que se ejecuta.
--
-- ORDEN: 00_login_aplicacion.sql -> schema.sql -> procedures.sql -> datos_prueba.sql
--
-- ANTES DE EJECUTAR: cambiar @clave por la misma contraseña que tiene
-- $password en config/database.php. Si se deja el valor de ejemplo, el
-- script se detiene con un error y no crea nada.
--
-- Requisitos: ejecutarlo con un usuario que pueda crear logins (por ejemplo,
-- la cuenta de Windows administradora) y tener activado el modo de
-- autenticacion mixto en SQL Server (Windows y SQL Server).
-- Se puede ejecutar varias veces sin error.


USE master;

DECLARE @clave NVARCHAR(128) = N'CAMBIAR_CLAVE';

IF @clave = N'CAMBIAR_CLAVE'
BEGIN
    THROW 50100, N'Edite @clave: debe ser la misma contraseña de config/database.php.', 1;
END

DECLARE @sql NVARCHAR(500);

IF NOT EXISTS (SELECT 1 FROM sys.server_principals WHERE name = N'administrador')
BEGIN
    SET @sql = N'CREATE LOGIN administrador WITH PASSWORD = N''' + REPLACE(@clave, '''', '''''')
             + N''', CHECK_POLICY = OFF;';
END
ELSE
BEGIN
    -- Si ya existe, se deja con la contraseña indicada para que coincida con la aplicacion
    SET @sql = N'ALTER LOGIN administrador WITH PASSWORD = N''' + REPLACE(@clave, '''', '''''')
             + N''', CHECK_POLICY = OFF;';
END

EXEC (@sql);

-- Permisos de desarrollo local: el login puede crear y usar la base de datos
IF IS_SRVROLEMEMBER('sysadmin', 'administrador') = 0
BEGIN
    ALTER SERVER ROLE sysadmin ADD MEMBER administrador;
END

PRINT 'Login administrador listo.';
GO