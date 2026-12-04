# Pendientes

- **Doble separación simultánea (Fase 1):** la prueba necesita dos conexiones reales y no funciona dentro de `DatabaseTransactions`. Resolverla en la Fase 1.
- **Producción sin SSH:** definir cómo ejecutar las migraciones (con el usuario dueño) y `php artisan users:create` antes del primer despliegue.
- **Copias de seguridad (antes de producción):** definir copias de seguridad automáticas de la base de datos en cPanel (frecuencia, retención y dónde se guardan) y probar una restauración completa antes de salir a producción. Si hay triggers, revisar su `DEFINER` al restaurar: apunta al usuario dueño de la cuenta original.
- **Dependabot:** antes de producción, configurar `.github/dependabot.yml` para actualizaciones de versión. El kit traía uno solo para GitHub Actions; se retiró en E0 para configurarlo completo en su momento.
- **Política de tratamiento de datos (antes de producción):** la redacta un abogado (Ley 1581 de 2012) y la consigue el dueño del producto. Debe incluir la regla de conservación de interesados: se eliminan 2 años después de su último movimiento, o antes si el titular lo pide. El admin la carga y publica en el panel (Fase 1, E5b); el formulario de contacto no se habilita mientras no haya una versión publicada.
