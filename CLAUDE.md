# CometaX — landing (cometax.click)

Sitio comercial de CometaX. **100% estático**, sin backend: se despliega solo a
GitHub Pages con la Action del repo. Verificado: cero `fetch`/`XHR`/`api/`, todo
por CDN, ninguna ruta local que pueda dar 404.

## Archivos

> **Desde 2026-11-09 el sitio es la v2** (estilo Defi FZ). Lo de abajo sobre la
> estructura de secciones y el shader describe la v1, que quedó en
> `index.backup-1109-v1.html`.

- `index.html` — **el sitio (v2)**. HTML + CSS + JS inline, sin Tailwind. Usa `assets/`.
- Hero (2026-11-09): recorrido por scroll tipo el MVP de pádel. 190 cuadros en `assets/hero/` armados con ffmpeg
  desde tomas ya hechas (CometaX-Promo + `Marcas-Promo/cometax/gemini-cometa.mp4`); el script y las propuestas viven en
  `~/Documents/GitHub/CometaX-Hero-Opciones/` (`hero-a/armar.sh`, `build.py`). **No usar tomas de Joseph programando.**
  Ojo: la clase `.fa` choca con Font Awesome; el hero usa prefijo `ed-`.
- `assets/` — capturas reales de Eventotes y RanKIT, clips de fondo (Higgsfield, desaturados),
  `logo-3d.webp` (imagen fija del logo 3D), fotos del equipo (de LinkedIn).
- `diagnostico/index.html` — cuestionario de 16 preguntas que recomienda un plan
  (reglas en `RULES`) y manda el resultado por WhatsApp o correo. i18n propio (`T.en`/`T.es`).
- `portafolio/index.html` — **generado**, no se edita a mano: el generador vive fuera del repo en
  `~/Documents/GitHub/CometaX-Hero-Opciones/portafolio-gen/` (`build.py` + `template.html` + `mid.json`;
  `python3 build.py` reescribe el HTML y valida que ES/EN tengan las mismas claves). Regla del usuario:
  **los clientes van sin nombre de empresa** ("Cliente confidencial · giro"), con marcas y datos sensibles
  difuminados en las capturas; las capturas de prototipos son de cuentas demo locales.
- `index.backup-1109-v1.html` — la landing anterior (con Social Hub y chatbot).
- `catalogo/` — PDFs que se descargan desde los botones bajo los planes (`pdf_plans`, `pdf_extra`):
  planes (IVA incluido) y servicios extra (sin IVA incluido). Se generan fuera del repo en
  `~/Documents/GitHub/CometaX-Consultoria/servicios-2026/` y se copian aquí; si cambian precios, actualizar los dos.
- `Landing/index.html` — copia de la **v1**; no se actualizó (la v2 depende de `assets/`).
- `index.backup-*.html` — respaldo previo a la reescritura de julio 2026.
- `frontend/`, `backend/` — otra app (Vite + TS), **no** es la landing.

v2: Three.js r128 + SVGLoader se cargan **después** y solo si el equipo da (modo ligero
automático; `?lite=1` lo fuerza). Font Awesome y Google Fonts (Archivo Black + Space Grotesk).
Planes: Essential/Growth/Enterprise del catálogo 2026 (aprobados por el usuario el 2026-11-09).
Dentro de `#plans` (2026-12-02): «para qué es» y límites en cada tarjeta, aviso de que es necesario leer los
Términos y condiciones vigentes antes de contratar (soporte no 24/7), tabla `#plan-compare` y `#plan-terms` con
resumen plegable. Sale de los Términos y condiciones v1.0, sección 04: si cambian, actualizar aquí también.
Mes a mes: la landing dice «precio sujeto a cambios», sin periodicidad; no se tocan los términos (decisión del usuario, 2026-12-02).
Los links "Diagnóstico gratis" van a `diagnostico/`; "Elegir plan" va a `cometax.click/panel/solicitar-cuenta?plan=` (la solicitud de cuenta con el plan marcado; al aprobarla, el contrato se prellena con ese plan).

## Estructura de la página (`<main id="view-home">`)

hero → services → cases → **compare (blanca)** → plans → panel → method → faq →
leadership → projects → philanthropy (blanca) → alliances (formulario) → final-cta

Hay una segunda vista oculta, `#view-hub` (Social Hub / carreras), que se alterna
con `showPage('home'|'hub')`.

## Reglas que NO se deben romper

### 1. i18n simétrico
`translations = { en: {...}, es: {...} }` con `data-i18n="clave"` en el HTML.
El literal del HTML es el **inglés**; el español vive solo en el diccionario.

- **Las dos listas deben tener exactamente las mismas claves** (hoy 310 c/u). Si
  agregas texto nuevo, agrégalo a EN **y** ES o el toggle mostrará inglés suelto.
- `toggleLanguage()` cambia el texto dentro de un `setTimeout(..., 200)`. Si
  verificas por script, **espera >300 ms** o leerás el valor viejo y creerás que
  está roto.

### 2. `.euro-style` es `display:inline-block`
Un badge `inline-flex` justo antes de un título `euro-style` **queda en la misma
línea y se encima** (el `scaleX(1.1)` lo monta encima). Ya pasó dos veces.

```html
<!-- MAL: el badge se encima con el h2 -->
<div class="inline-flex ...">badge</div>
<h2 class="euro-style ...">TÍTULO</h2>

<!-- BIEN -->
<div class="flex w-max ...">badge</div>
<div class="euro-wrapper block"><h2 class="euro-style ...">TÍTULO</h2></div>
```

### 3. Las secciones oscuras van SIN fondo propio
El fondo es **un solo campo continuo**: `.space-field` en `<main>` (gradiente +
estrellas por `::before`) más cuatro `.space-orb` (nubes violeta).

Las secciones oscuras son **transparentes** a propósito. Si le pones `bg-[#020202]`
a una, tapa el resplandor de la anterior y **aparece una costura visible** — ese
era el bug de "se ve cortado". Las únicas con fondo propio son las dos blancas
(`#compare`, filantropía) y el hero.

Si una sección lleva contenido en flujo normal, dale `relative z-10` al wrapper
interno para que quede sobre el `::before` del campo.

## El hero (shader del cometa)

`initHeroAnimation()` monta un quad a pantalla completa con `ShaderMaterial`.
No hay partículas ni geometría: **todo es un fragment shader**.

- `cometAt(p, ct, cycle, start, dir, sizeMul, lav)` dibuja un cometa (cabeza,
  halo, cola que se abre). Se llama **dos veces**, desfasadas medio ciclo, para
  que nunca haya pantalla vacía.
- Ciclo ≈ **8.9 s** por cruce (`u_time * 0.27`, `cycle = 2.4`).
- Además: campo de estrellas + nebulosa violeta (fbm).
- Paleta: negro / blanco / violeta (`rankit-purple` #7c3aed).

Ajustes rápidos: velocidad → `u_time * 0.27`; tamaño → los divisores `18.0`
(cabeza) y `5.0` (halo); largo de cola → `1.1`; brillo → los multiplicadores al
final de `cometAt`.

## Formulario → WhatsApp

No hay backend, así que `sendLead()` **arma el mensaje y lo abre en WhatsApp**
(`WA_NUMBER`). Lee `#f-name`, `#f-email`, `#f-type`, `#f-msg` y respeta el idioma
activo. No lo conviertas en un POST a menos que agreguen backend o un servicio
tipo Formspree.

## Datos reales (del catálogo comercial 2026)

- **Correo**: cometax@cometax.click · **Tel/WhatsApp**: +52 55 3235 1392
- **IG**: @cometaxcompany · **Dominio**: cometax.click
- **Planes**: Básico $28,000 MXN/mes (domiciliado $26,000 · 40 h equipo) ·
  Pro $52,000 (domiciliado $50,000 · 80 h) · a medida se cotiza 30/40/30
- **Comparativo**: contratar 1 dev senior en nómina = $35,000–55,000 MXN/mes
- Fundadores: Joseph Fabrizzio Hernández (CEO, arquitectura) y José Ángel
  Soriano (co-founder, comercial)

**No inventes cifras ni casos.** Los casos que se muestran son reales y salen
del CV de Joseph: plataforma con millones de documentos, rescate de una aseguradora
migrada a AWS sin código fuente, y arquitectura resiliente multisucursal.
La bio y los casos van **generales a propósito**: sin giros de clientes ni número de sucursales.

Precios desde 2026-11-10 (6 meses / mes a mes, MXN): Essential 20,000 / 23,500,
Growth 43,000 / 50,500, Enterprise 61,000 / 72,000; vigencia dic 2026 – ene 2027.
**Los planes llevan el IVA incluido; los servicios extra (proyectos, IA, landings) van sin IVA incluido.**
Se dice en grande: aviso `pl_vat_big` arriba de los planes, `vat_incl` ("IVA incl.") junto a cada
precio de plan en la landing y el comparativo, y `vat_big` al inicio del plan recomendado en
`diagnostico/`; ahí `vat_short` ("sin IVA") queda solo para los servicios.

⚠️ Este archivo se publica en cometax.click/CLAUDE.md: no escribir aquí nada interno.

## Cómo verificar cambios

El panel de preview reporta `document.visibilityState === "hidden"`, así que el
navegador **congela `requestAnimationFrame`**: el canvas se lee negro y los
screenshots se cuelgan. Eso **no** significa que el shader esté roto.

- Para validar GLSL: extrae el `fragmentShader` del HTML y **compílalo a mano**
  en un contexto WebGL desechable (`getShaderParameter(..., COMPILE_STATUS)`).
- `readPixels` / `drawImage` sobre el canvas no son fiables sin
  `preserveDrawingBuffer`.
- `<html>` tiene `scroll-smooth`: `scrollIntoView` es asíncrono. Para medir
  posiciones, asigna `window.scrollTo` directo.
- Revisa siempre la consola: un error de sintaxis en el `<script>` **tumba todo**
  (i18n, Three.js, el formulario). Una vez se coló un paréntesis de ancho
  completo (`）`) — si algo deja de funcionar por completo, busca eso primero.

Para previsualizar de verdad: copia `index.html` a una carpeta local, sírvela
(`python -m http.server`) y ábrela en el navegador real del usuario.

## Pendientes

- [ ] **Confirmar el número de WhatsApp** (`WA_NUMBER`) — se tomó del PDF, sin confirmar.
- [ ] Falta la URL del LinkedIn de la empresa (los enlaces siguen en `#`).
- [ ] La foto de Joseph usa el avatar de GitHub; José Ángel es un monograma "JA".
- [ ] Las tarjetas siguen en oro/cyan mientras el hero es violeta — decidir si se
      unifica la paleta.
