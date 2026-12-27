(function () {
  function currentThemeMode() {
    const scheme = document.body.getAttribute('data-md-color-scheme');
    return scheme === 'slate' ? 'dark' : 'light';
  }

  function resolveViewerBaseUrl() {
    const fullscreenLink = document.getElementById('bp-api-fullscreen');
    if (fullscreenLink && fullscreenLink.getAttribute('href')) {
      return fullscreenLink.getAttribute('href').split('?')[0];
    }
    return '../api-reference.html';
  }

  function syncFrameTheme(frame) {
    const theme = currentThemeMode();

    try {
      if (frame.contentWindow) {
        frame.contentWindow.postMessage({ type: 'bp-theme', theme: theme }, '*');
      }
    } catch (_err) {
      // Ignore cross-origin postMessage errors if any.
    }
  }

  function initOpenApiFrame() {
    const frame = document.getElementById('bp-openapi-frame');
    if (!frame) {
      return;
    }

    const theme = currentThemeMode();
    const baseSrc = resolveViewerBaseUrl();
    const targetSrc = baseSrc + '?theme=' + encodeURIComponent(theme);

    if (frame.getAttribute('src') !== targetSrc) {
      frame.setAttribute('src', targetSrc);
    }

    const fullscreenLink = document.getElementById('bp-api-fullscreen');
    if (fullscreenLink) {
      fullscreenLink.setAttribute('href', targetSrc);
    }

    frame.addEventListener('load', function () {
      syncFrameTheme(frame);
    });
  }

  const observer = new MutationObserver(function () {
    const frame = document.getElementById('bp-openapi-frame');
    if (frame) {
      syncFrameTheme(frame);
      const fullscreenLink = document.getElementById('bp-api-fullscreen');
      if (fullscreenLink && fullscreenLink.getAttribute('href')) {
        const baseHref = fullscreenLink.getAttribute('href').split('?')[0];
        fullscreenLink.setAttribute('href', baseHref + '?theme=' + encodeURIComponent(currentThemeMode()));
      }
    }
  });

  observer.observe(document.body, {
    attributes: true,
    attributeFilter: ['data-md-color-scheme']
  });

  if (typeof document$ !== 'undefined') {
    document$.subscribe(initOpenApiFrame);
  } else {
    document.addEventListener('DOMContentLoaded', initOpenApiFrame);
  }
})();
