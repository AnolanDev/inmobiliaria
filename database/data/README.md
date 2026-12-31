# Datos de referencia

## `divipola.csv`

Departamentos y municipios de Colombia (1.122 filas: municipios, áreas no municipalizadas y la isla de San Andrés), cargados por la migración `load_colombia_locations`.

- **Fuente:** "DIVIPOLA - Códigos municipios", Departamento Administrativo Nacional de Estadística (DANE), publicado en datos.gov.co (conjunto `gdxc-w37w`). Descargado el 2026-12-04.
- **Licencia:** Creative Commons Atribución-CompartirIgual 4.0 Internacional (CC BY-SA 4.0). Este archivo derivado se distribuye bajo la misma licencia.
- **Cambios respecto a la fuente:**
  - columnas renombradas al inglés y sin `tipo_municipio`;
  - nombres pasados de mayúsculas a formato de título, con "de", "del", "y" y "e" en minúscula, y "la", "las", "los" y "el" en minúscula después de "de" o "del" (por ejemplo "San Pedro de los Milagros");
  - coordenadas con punto decimal en lugar de coma;
  - filas ordenadas por código de municipio.

Son datos públicos de referencia, no datos personales ni del negocio.
