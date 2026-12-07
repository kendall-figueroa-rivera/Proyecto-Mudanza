-- Archivo: 05_estado_eliminada_resenas.sql
-- Modulo: Administrador
-- Responsable: Josué Azofeifa
-- Descripcion: Habilita la eliminación lógica de reseñas en bases existentes.

USE plataforma_mudanzas;
GO

SET XACT_ABORT ON;

BEGIN TRANSACTION;

ALTER TABLE dbo.resenas
    DROP CONSTRAINT IF EXISTS ck_resenas_estado;

ALTER TABLE dbo.resenas WITH CHECK
    ADD CONSTRAINT ck_resenas_estado
    CHECK (estado IN ('visible', 'oculta', 'eliminada'));

COMMIT TRANSACTION;
GO