# Marca: Trazo

**Trazo** es el nombre del *Gestor de tareas por proyecto* (Programación III, ITLA). Es una marca hermana de **Silverpro**, la firma personal del autor: comparte su estética (negro, plata, trazos limpios), pero tiene su propio isotipo y no imita el monograma «SP».

> **Eslogan:** Cada tarea en su lugar. Cada cambio, con firma.

## Nombre

**Elegido: Trazo.**
- Un *trazo* es una línea hecha con intención. Cada tarea avanza por su flujo como un trazo continuo.
- «Con firma» remite al historial de auditoría, donde cada cambio queda con su autor.
- Además, conecta con el trazo caligráfico de Silverpro sin copiarlo.
- Es corto, se pronuncia igual en español e inglés y funciona en minúsculas como logotipo.

Otras opciones que se consideraron:

| Nombre | Por qué | Eslogan |
|---|---|---|
| Cauce | El trabajo fluye por un camino definido, sin desbordarse | Tu proyecto, en su cauce. |
| Vértice | El punto donde se encuentran tareas, personas y decisiones | Donde el equipo converge. |
| Plomada | La herramienta que mantiene todo derecho y a plomo: orden y precisión | Proyectos a plomo. |
| Hilván | La puntada que une las piezas antes de la costura final | Une cada pieza del proyecto. |

## Logotipo

| Archivo | Uso |
|---|---|
| `public/assets/img/brand/trazo-claro.svg` | Isotipo + nombre, para fondos claros |
| `public/assets/img/brand/trazo-oscuro.svg` | Isotipo + nombre, para fondos oscuros |
| `public/assets/img/brand/trazo-icono.svg` | Solo el isotipo |
| `public/favicon.svg`, `public/favicon-32.png`, `public/apple-touch-icon.png` (180×180) | Favicon e icono de acceso directo |

- **Isotipo:** un cuadro de esquinas redondeadas, en plata o grafito, con una marca de verificación en azul acero. El último tramo de la marca sale del cuadro como un trazo fino: la tarea terminada que sigue su camino.
- **Logotipo:** «trazo» en minúsculas, en Manrope 700.
- En las páginas, el logo se dibuja en línea con `web_logo()` de `src/vista.php`, así que no hay que mantener otra copia.
- **Área de respeto:** alrededor del logo deja libre al menos la mitad de la altura del isotipo.
- **No:** cambiar sus colores fuera de la paleta, deformarlo, ponerle sombras ni combinarlo con el monograma de Silverpro.

## Paleta

Todas las variables están en `public/assets/css/brand.css`.

| Variable | Color | Uso |
|---|---|---|
| `--trz-negro` | `#0E0E10` | Fondos oscuros, barra de navegación, textos fuertes |
| `--trz-grafito` | `#1C1C21` | Texto principal |
| `--trz-pizarra` | `#2A2B31` | Bordes sobre fondo oscuro |
| `--trz-plata` | `#C9CCD3` | Detalles, botón «plata», texto sobre fondo oscuro |
| `--trz-plata-oscura` | `#6B7079` | Texto secundario (4,5:1 sobre la niebla) |
| `--trz-niebla` | `#F4F5F7` | Fondo de las páginas |
| `--trz-acento` | `#3A6EA5` | **Acento único (azul acero):** botones primarios y enlaces. 5,3:1 con el blanco |
| `--trz-acento-claro` | `#7FA6D1` | El acento sobre fondos oscuros. 7,6:1 con el negro |
| `--trz-exito` | `#2E7D5B` | Éxito, tareas completadas |
| `--trz-alerta` | `#B7791F` | Alertas, tareas en revisión |
| `--trz-error` | `#B23B3B` | Errores, acciones destructivas |

Las variables de Bootstrap (`--bs-primary`, `--bs-success`, `--bs-danger`, enlaces y foco) se reescriben con esta paleta. Así, los componentes de Bootstrap ya salen con la marca.

## Tipografía

- **Títulos:** Manrope (600, 700 y 800). Es geométrica y elegante, y acompaña al logotipo.
- **Texto:** Inter (400, 500 y 600). Se lee bien en tablas y formularios.
- **Respaldo:** `"Segoe UI", system-ui, -apple-system, Arial, sans-serif`.
- Ambas fuentes se cargan desde Google Fonts. Si no cargan, la aplicación se ve con la fuente de respaldo.

## Firma de Silverpro (marca de agua)

El logo de Silverpro (`docs/marca/Logo_silverpro.jpeg`, original sin cambios) se procesó con Pillow sin redibujarlo:
- La luminosidad pasó al canal alfa y el fondo negro quedó transparente.
- Se recortó al contenido, con margen.

Resultan dos versiones en `public/assets/img/brand/`:
- `silverpro-blanco.png`, para fondos oscuros;
- `silverpro-oscuro.png`, para fondos claros.

Dónde aparece:
1. **Pie de todas las páginas:** logo pequeño con opacidad del 50 % junto al texto «Propiedad de Silverpro · Programación III · ITLA» (`web_firma()`).
2. **Marca de agua** en la landing, en las pantallas de acceso y en el panel interno (`web_marca_agua()`):
   - opacidad del 5 %, en la esquina inferior derecha;
   - `pointer-events: none`, así que nunca intercepta clics;
   - queda detrás del contenido;
   - `alt=""` y `aria-hidden`, porque es decorativa.
3. **Pie de los correos:** como texto, porque los clientes de correo suelen bloquear las imágenes (`src/correo_plantilla.php`).
4. **Impresión** (por ejemplo, la pantalla Reportes): el pie con la firma se conserva. No hay reportes exportables a archivo.

**Para ajustarla o quitarla:** edita o elimina la regla `.watermark-silverpro` de `brand.css`. Basta con `display: none` para ocultarla en toda la aplicación.

## Correos

`bin/enviar_correos.php` envuelve cada mensaje de la cola en la plantilla HTML de `src/correo_plantilla.php`:
- **Encabezado:** negro, con el isotipo como carácter y el nombre «trazo».
- **Cuerpo:** botón para los enlaces y código destacado.
- **Pie:** la firma de Silverpro.

Los estilos van en línea y no hay imágenes externas. El texto plano original se envía como alternativa (`AltBody`), y la cola sigue guardando texto plano.

## Accesibilidad

- **Contraste:** todos los textos cumplen al menos 4,5:1 sobre su fondo.
- **Foco:** siempre visible, con un contorno de 3 px en `--trz-acento-claro`.
- **Movimiento:** las animaciones son suaves y se desactivan con `prefers-reduced-motion`.
- **Landing:** tiene el enlace «Saltar al contenido», y el mockup del tablero tiene una descripción con `role="img"`.
