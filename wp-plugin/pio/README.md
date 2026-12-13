# Plugin `pio` para WordPress

Puntos de interés, rutas y códigos QR de la app Pío, con API REST en `/wp-json/pio/v1`.
Modelo de datos y endpoints: `03-modelo-datos-api.md` (docs del proyecto).

## De dónde salen los puntos (D19)

- **En turismocazorla.info:** Pío usa los **Puntos de Interés que ya tiene la web** (tipo de Toolset `puntos-de-interes`).
  La ubicación es el campo de Toolset Maps `ubicacion` (`{lat,lng}` o una dirección en texto), las categorías son las del blog
  y el teléfono, la web, la dirección y las imágenes salen de sus campos de Toolset. Pío no crea otro tipo de puntos ni toca sus permisos (Toolset Access).
- **En una web sin ese tipo:** Pío registra su propio tipo `pio_punto` (con metas `lat`/`lng`) y el importador de la demo.
- Todo pasa por `includes/origen.php`; el tipo externo se puede cambiar con el filtro `pio_tipo_externo`.

## Instalar (primero en una copia de pruebas)

1. Escritorio → Plugins → Añadir nuevo → Subir plugin → `pio-plugin-0.6.0.zip` → Activar. Guía completa de la 0.6: `docs/instalar-0.6.md`.
2. Si ya estaba una versión anterior, basta con subir el zip y aceptar «Reemplazar la versión actual»: los permisos nuevos se aplican solos al entrar en el escritorio.
3. Solo en una web sin puntos propios: Puntos de interés → **Importar demostración** → Importar (crea como **borradores** los 7 puntos y las 2 rutas de `app/src/data/demo.ts`; los 4 monumentos entran ya verificados). En la web real no hace falta: basta con añadir un punto a mano.

Necesita PHP 8.0 o superior.

## Ajustes → Pío (0.6.0)

- **Tipos de contenido (D20):** cada tipo público de la web puede salir como **Punto** (mapa, lista, RA), como **Sendero**
  (trazado GPX, distancia, desnivel) o no salir. Por defecto: `puntos-de-interes` = Punto y `senderos` = Sendero.
  Solo el tipo principal de puntos se verifica en el mapa; los demás salen como «ubicación aproximada».
- **Campos de senderos:** de qué campo de Toolset sale cada dato. «Automático» los reconoce por el nombre.
- **Campos de Toolset que lee Pío:** el grupo «Horarios PDI», los campos de los senderos y lo que da la API para un ID.

## Horarios (D21)

Del grupo de Toolset **«Horarios PDI»** (filtro `pio_nombre_grupo_horarios`), leyendo cada campo por su nombre: días
(lunes…domingo, «lunes a viernes», «fin de semana»), desde/hasta, precios, notas, «actualizado» y el resto como «otros».
Admite grupos repetibles (una fila por temporada) y campos con JSON `[{desde, hasta, dias}]`. La API devuelve `horario`
(texto) y `horarios` (estructurado); se puede ajustar con el filtro `pio_horario_punto`.

## Senderos, audioguías y mochila (D10, D12)

- `GET /senderos` y `GET /senderos/{id}`: datos de los campos y, si faltan, del GPX; trazado simplificado, perfil, waypoints y paradas.
- Caja **«Pío · audioguía y sendero»** en el editor: audioguía (MP3) en puntos y senderos; GPX y paradas en senderos. Se pueden subir `.gpx`.
- Categorías (0.6.1): cada una lleva `icono`, que se elige en su pantalla («Icono en Pío»; sin elegir, el de su slug). Código en `includes/iconos.php`; los nombres son los de `app/src/components/Icono.tsx`.
- `GET /ajustes` (0.6.1): `{ "marcador": "punto" | "icono" | "mira" }`, el marcador de la cámara RA, igual para todos. Solo se elige en Ajustes → Pío.
- `GET /paquete/{ruta|sendero}/{id}`: archivos (fotos, audios) con su tamaño y la zona del mapa, para la mochila de la app.

## Idiomas (D11)

Todas las rutas aceptan `?lang=`. Con WPML o Polylang se devuelve la traducción; la respuesta lleva `Content-Language`.

## Verificar en el mapa (D18)

Puntos de interés → **Verificar en el mapa** (también en la barra superior: «Verificar puntos»).

- Pin **rojo**: sin verificar. Pin **azul de Pío**: verificado.
- Al pinchar un pin: arrástralo y pulsa **Guardar y verificar**, o pulsa **Estoy aquí: usar mi posición** desde el propio sitio (muestra la precisión del GPS).
- Se guarda lat, lng, quién, cuándo y cómo (mapa o GPS con su precisión).
- Si las coordenadas cambian después por cualquier vía, el punto vuelve a «sin verificar».
- Mapas: Calles (OpenStreetMap), Satélite (PNOA del IGN y Esri) y Relieve (OpenTopoMap).
- El GPS del móvil solo funciona si la web va por **HTTPS**.

### Quién puede usarla

| Rol | Puntos | Verificar |
|---|---|---|
| Administrador | Todos | Todos |
| Gestor de puntos (`pio_gestor`) | Solo los suyos (autor) | Solo los suyos |
| Editor | Todos | No |

## Datos de demostración

`datos/demo.json` se genera desde la app: `cd app && npm run exportar-demo-wp`. No se edita a mano.

## Librerías incluidas

- Leaflet 1.9.4 (`assets/vendor/leaflet/`, licencia BSD-2-Clause).
