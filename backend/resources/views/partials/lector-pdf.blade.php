{{--
  Lector de PDF dentro de la página (pdf.js) que sabe si la persona llegó al final.
  Al llegar: quita `disabled` a los elementos [data-requiere-lectura="{{ $id }}"],
  llena los inputs [data-lectura-segundos] / [data-lectura-paginas] y muestra el aviso.
  Parámetros: $url (PDF), $id (nombre del lector), $alto (clase de altura, opcional).
--}}
<div class="rounded-card border border-white/10 bg-zinc-200">
  <div id="lector-{{ $id }}" class="{{ $alto ?? 'h-[70vh]' }} overflow-y-auto rounded-t-card px-2 py-3 sm:px-4" tabindex="0" aria-label="Documento para leer">
    <p class="py-20 text-center text-sm text-zinc-600" data-cargando>Cargando el documento…</p>
  </div>
  <div class="flex flex-wrap items-center justify-between gap-2 rounded-b-card border-t border-zinc-300 bg-white px-4 py-2.5 text-xs text-zinc-700">
    <span data-progreso>Desplázate hasta el final para continuar.</span>
    <a href="{{ $url }}" target="_blank" class="underline">Abrir en otra pestaña</a>
  </div>
</div>

@once
  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
@endonce
<script>
(function () {
  const caja = document.getElementById(@json('lector-'.$id));
  const pie = caja.parentElement.querySelector('[data-progreso]');
  const inicio = Date.now();
  let paginas = 0, terminado = false;
  pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

  function revisar() {
    if (terminado || !paginas) return;
    const visto = Math.min(100, Math.round((caja.scrollTop + caja.clientHeight) / caja.scrollHeight * 100));
    pie.textContent = visto >= 99 ? '' : `Llevas ${visto} % — desplázate hasta el final para continuar.`;
    if (caja.scrollTop + caja.clientHeight >= caja.scrollHeight - 40) {
      terminado = true;
      const seg = Math.round((Date.now() - inicio) / 1000);
      pie.innerHTML = '<b style="color:#047857">✓ Llegaste al final del documento.</b>';
      document.querySelectorAll(@json('[data-requiere-lectura="'.$id.'"]')).forEach(el => { el.disabled = false; el.classList.remove('opacity-50'); });
      document.querySelectorAll(@json('[data-lectura-segundos="'.$id.'"]')).forEach(el => el.value = seg);
      document.querySelectorAll(@json('[data-lectura-paginas="'.$id.'"]')).forEach(el => el.value = paginas);
    }
  }

  pdfjsLib.getDocument({ url: @json($url), isEvalSupported: false }).promise.then(async (doc) => {
    caja.querySelector('[data-cargando]').remove();
    const ancho = caja.clientWidth - 16;
    for (let n = 1; n <= doc.numPages; n++) {
      const pagina = await doc.getPage(n);
      const base = pagina.getViewport({ scale: 1 });
      const vista = pagina.getViewport({ scale: (ancho / base.width) * (window.devicePixelRatio || 1) });
      const lienzo = document.createElement('canvas');
      lienzo.width = vista.width; lienzo.height = vista.height;
      lienzo.style.width = '100%'; lienzo.className = 'mx-auto mb-3 block bg-white shadow';
      caja.appendChild(lienzo);
      await pagina.render({ canvasContext: lienzo.getContext('2d'), viewport: vista }).promise;
    }
    paginas = doc.numPages;
    revisar();
  }).catch(() => {
    caja.innerHTML = '<p class="py-20 text-center text-sm text-red-700">No se pudo mostrar el documento. Ábrelo en otra pestaña y léelo completo.</p>';
    // Sin lector no se puede comprobar la lectura: se habilita al abrirlo aparte.
    caja.parentElement.querySelector('a[target=_blank]').addEventListener('click', () => { paginas = 1; setTimeout(() => { caja.scrollTop = caja.scrollHeight; terminado = false; revisar(); }, 15000); });
  });
  caja.addEventListener('scroll', revisar, { passive: true });
})();
</script>
