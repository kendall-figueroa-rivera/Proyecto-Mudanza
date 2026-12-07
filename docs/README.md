# Carpeta docs

Coloquen aquí:
- El documento IEEE (PDF o Word)
- Las imágenes del sitemap (Fig. 1)
- El diagrama entidad-relación (Fig. 2)
- El diagrama relacional (Fig. 3)

---

## Usuario administrador

El administrador **ya viene incluido** en `database/datos_prueba.sql`, así que no hay que crearlo a mano:

- Correo: `admin@mudaconecta.com`
- Contraseña: `Mudanza2026` (la misma de todas las cuentas de prueba; ver el `README.md` de la raíz del proyecto)

No confundir con la contraseña de SQL Server que está en `config/database.php`: esa es del login `administrador`
de la base de datos, no de la cuenta de la página.

### Solo si la base se creó SIN los datos de prueba

El administrador no se registra desde la página, así que hay que crearlo con un procedimiento. Pasos:

1. Genera el hash de la contraseña que quieras usar (mínimo 8 caracteres). En PowerShell o Git Bash:

   ```
   C:\xampp\php\php.exe -r "echo password_hash('TU_CONTRASENA', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Copia el texto largo que aparece (empieza con `$2y$`).

2. En SSMS abre una consulta nueva (Ctrl + N), conectada a la base `plataforma_mudanzas`, pega este script
   y cambia `PEGA_AQUI_EL_HASH_GENERADO` por el texto del paso 1, **dejándolo entre comillas simples**:

   ```sql
   USE plataforma_mudanzas;
   GO

   DECLARE @id_rol INT;

   SELECT @id_rol = id_rol
   FROM roles
   WHERE nombre = 'administrador';

   EXEC dbo.sp_registrar_usuario
       @id_rol = @id_rol,
       @nombre = N'Administrador',
       @correo = 'admin@mudaconecta.com',
       @password_hash = 'PEGA_AQUI_EL_HASH_GENERADO',
       @telefono = NULL;
   GO
   ```

3. Inicia sesión en la página con `admin@mudaconecta.com` y la contraseña que elegiste en el paso 1.

Si la base **ya tiene** los datos de prueba, no hagas esto: el correo `admin@mudaconecta.com` ya existe y el
procedimiento responderá que el correo ya está registrado.
