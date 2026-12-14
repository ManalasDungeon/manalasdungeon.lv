// Galleria – häivytys latauksessa + PhotoSwipe 5 -lightbox (pyyhkäisy, zoom, näppäimistö)
const PSWP = 'https://cdn.jsdelivr.net/npm/photoswipe@5.4.4/dist/';

document.querySelectorAll('.ph img, .card img').forEach((img) => {
  const done = () => img.classList.add('ok');
  if (img.complete && img.naturalWidth) done();
  else {
    img.addEventListener('load', done, { once: true });
    img.addEventListener('error', done, { once: true });
  }
});

const root = document.querySelector('.pswp-gallery');
if (root) {
  const t = root.dataset;
  const { default: PhotoSwipeLightbox } = await import(PSWP + 'photoswipe-lightbox.esm.min.js');

  const lightbox = new PhotoSwipeLightbox({
    gallery: '.pswp-gallery',
    children: 'a.ph',
    pswpModule: () => import(PSWP + 'photoswipe.esm.min.js'),
    bgOpacity: 0.96,
    showHideAnimationType: 'zoom',
    loop: false,
    wheelToZoom: true,
    closeTitle: t.tClose,
    zoomTitle: t.tZoom,
    arrowPrevTitle: t.tPrev,
    arrowNextTitle: t.tNext,
    errorMsg: t.tError,
  });

  lightbox.on('uiRegister', () => {
    const pswp = lightbox.pswp;

    pswp.ui.registerElement({
      name: 'caption',
      order: 9,
      isButton: false,
      appendTo: 'root',
      onInit: (el) => {
        const update = () => {
          const a = pswp.currSlide?.data?.element;
          el.replaceChildren();
          if (!a) return;
          const cap = a.dataset.caption || '';
          const date = a.dataset.date || '';
          if (cap) {
            const p = document.createElement('p');
            p.textContent = cap;
            el.append(p);
          }
          if (date) {
            const s = document.createElement('span');
            s.textContent = date;
            el.append(s);
          }
          el.hidden = !(cap || date);
        };
        pswp.on('change', update);
        pswp.on('afterInit', update);
      },
    });

    if (root.dataset.orig) {
      pswp.ui.registerElement({
        name: 'download',
        order: 8,
        isButton: true,
        tagName: 'a',
        title: t.tDownload,
        html: {
          isCustomSVG: true,
          inner: '<path d="M20.5 14.3 17.1 18V10h-2.2v7.9l-3.4-3.6L10 16l6 6.1 6-6.1ZM23 23H9v2h14Z" id="pswp__icn-download"/>',
          outlineID: 'pswp__icn-download',
        },
        onInit: (el) => {
          el.setAttribute('download', '');
          el.setAttribute('rel', 'noopener');
          const update = () => {
            const href = pswp.currSlide?.data?.element?.dataset.orig;
            el.href = href || '#';
            el.style.display = href ? '' : 'none';
          };
          pswp.on('change', update);
          pswp.on('afterInit', update);
        },
      });
    }
  });

  lightbox.init();
}
