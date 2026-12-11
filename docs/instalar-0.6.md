# Instalar Pío 0.6 (plugin y app) y lo que queda por hacer a mano

Versión del 11/12/2026. Plugin **0.6.0** y app con senderos, horarios, audioguías y mochila sin conexión.

> **Estado comprobado el 11/12:** en turismocazorla.info ya está el plugin **0.5.0** (la API responde a `/viaje`)
> y en pio.turismocazorla.info está la app del **28/11** (index.html del 28/11, 16:23). Así que la instalación
> pendiente de la 0.4.0 ya se hizo: ahora toca pasar a la 0.6.0.

## 1. Plugin en turismocazorla.info (5 min)

1. Escritorio → Plugins → Añadir nuevo → **Subir plugin** → `pio-plugin-0.6.0.zip` → **Reemplazar la versión actual**.
2. **Ajustes → Pío**:
   - **Tipos de contenido:** «Puntos de Interés» = Punto y «Senderos» = Sendero (ya vienen así). Si quieres que salgan
     también, por ejemplo, los «Spots fotográficos», ponlos como Punto. Pulsa **Guardar cambios** una vez aunque no cambies nada.
   - **Campos de senderos:** Pío adivina qué campo de Toolset es la distancia, la duración, el desnivel, la dificultad y el
     punto de inicio. Revisa que «Automático (…)» señale el campo correcto; si no, elige el bueno.
   - Abajo, **Campos de Toolset que lee Pío → Probar con un contenido**: pon el ID de un lugar con horario (por ejemplo
     22205, Centro Etnográfico) y el de un sendero (22144, Chimeneas del Negratín) y mira que el horario y los datos salgan bien.
     Si algo sale raro, copia lo que enseña y pásamelo.
3. **LiteSpeed Cache → Purgar todo** (la API cambia de forma).
4. Comprueba en el navegador:
   - `https://turismocazorla.info/wp-json/pio/v1/puntos/22205?lang=es` → trae `horarios` con los días.
   - `https://turismocazorla.info/wp-json/pio/v1/senderos?lang=es` → la lista de senderos.
   - `https://turismocazorla.info/wp-json/pio/v1/paquete/ruta/22760?lang=es` → la lista de archivos de la ruta monumental.

### Para que las audioguías funcionen sin conexión en iPhone

Safari pide los audios por trozos y la app solo puede servirlos así si el servidor deja leerlos desde
pio.turismocazorla.info (CORS). Añade al final de `wp-content/uploads/.htaccess` (créalo si no existe):

```apache
<IfModule mod_headers.c>
  <FilesMatch "\.(mp3|m4a|jpg|jpeg|png|webp)$">
    Header set Access-Control-Allow-Origin "*"
  </FilesMatch>
</IfModule>
```

Las fotos ya llegan por el CDN (exactdn), que sí lo permite.

## 2. App en pio.turismocazorla.info (5 min)

1. Descomprime `pio-app-dist.zip` y sube **todo su contenido** (incluido `.htaccess`, `sw.js` y `sw-mochila.js`) a la carpeta
   del subdominio, sustituyendo lo que haya.
2. Abre `https://pio.turismocazorla.info/mochila`: si ves la pestaña **Mochila** abajo, es la versión nueva.
   En el móvil, si sigue la antigua, cierra la app del todo y vuelve a abrirla (el service worker se actualiza solo).

## 3. Pruebas en la calle (lo que solo puedes hacer tú)

- **Ruta monumental con RA calibrada:** Calibrar desde un mirador con el Castillo de la Yedra a más de 120 m; recorrer la ruta
  con «Llévame a la parada N» y sellar con QR o desde la ficha. Apuntar en `04-roadmap.md` (Resultados) GPS, desvío de etiquetas y batería.
- **Mochila en modo avión:** con wifi, abre la ruta monumental y pulsa el botón de la mochila (abajo a la izquierda). Cuando
  salga el ✓, activa el modo avión y abre la app: la ruta, sus fichas, fotos y el mapa «Calles» de la zona deben verse.
  Prueba también un sendero. Mira en la pestaña Mochila cuánto ocupa y si dice que el navegador no la borrará.
- **Verificar San Isicio:** Puntos de interés → Verificar en el mapa → Ermita de San Isicio → «Estoy aquí» desde la puerta.
  Con eso la ruta monumental queda 8 de 8.
- **Elegir el sendero de prueba:** propongo el **SL-A 265 Castillo de Cinco Esquinas** o el del **río Cerezuelo** si está en la web (el de las balizas
  de Sendas de Cazorla), por cercanía al casco. Baja su GPX (Wikiloc, IGN o la Junta), súbelo en la caja **«Pío · audioguía y sendero»**
  del editor del sendero y, si quieres, pon como paradas los IDs de los puntos que pasa. Luego prueba la mochila en ese sendero sin cobertura.

## 4. Audioguías

En la caja **«Pío · audioguía y sendero»** del editor de cada punto (o sendero): **Elegir audio** → MP3 mono a 64–96 kbps
(1 minuto ≈ 0,5–0,7 MB). En la ficha de la app aparece el reproductor y el botón «Escuchar» pasa a usar la grabación en vez de la voz del móvil.
