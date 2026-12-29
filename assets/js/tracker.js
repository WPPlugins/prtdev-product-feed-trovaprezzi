(function () {
  if (typeof PRTDFTTracker === 'undefined') return;

  function getCookie(name) {
    var nameEq = name + '=';
    var parts = document.cookie ? document.cookie.split(';') : [];
    for (var i = 0; i < parts.length; i++) {
      var c = parts[i].trim();
      if (c.indexOf(nameEq) === 0) return decodeURIComponent(c.substring(nameEq.length));
    }
    return '';
  }

  function setCookie(name, value, maxAgeSeconds) {
    var cookie = name + '=' + encodeURIComponent(value) + '; Max-Age=' + String(maxAgeSeconds) + '; Path=/';
    if (window.location.protocol === 'https:') cookie += '; SameSite=None; Secure';
    else cookie += '; SameSite=Lax';
    document.cookie = cookie;
  }

  function readParam(name) {
    try {
      var params = new URLSearchParams(window.location.search);
      return String(params.get(name) || '');
    } catch (e) {
      return '';
    }
  }

  function readVariantId() {
    if (parseInt(PRTDFTTracker.variantId || 0, 10) > 0) return parseInt(PRTDFTTracker.variantId || 0, 10);
    var variationId = parseInt(readParam('variation_id') || '', 10);
    if (variationId > 0) return variationId;
    var variantId = parseInt(readParam('variant') || '', 10);
    if (variantId > 0) return variantId;
    return 0;
  }

  function sendTrackingRequest(endpoint, payload) {
    try {
      var params = new URLSearchParams();
      params.set('shop_id', String(payload.shop_id || ''));
      params.set('product_id', String(payload.product_id || 0));
      params.set('variant', String(payload.variant_id || 0));
      params.set('collection_id', String(payload.collection_id || 0));
      params.set('brand', String(payload.brand || ''));
      params.set('handle', String(payload.handle || ''));
      params.set('title', String(payload.title || ''));
      params.set('variant_title', String(payload.variant_title || ''));
      params.set('image', String(payload.image || ''));
      params.set('utm_source', String(payload.utm_source || ''));
      params.set('page_url', String(payload.page_url || ''));
      params.set('referrer', String(payload.referrer || ''));
      params.set('user_agent', String(payload.user_agent || ''));
      params.set('_ts', String(Date.now()));

      var url = endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&') + params.toString();

      if (navigator.sendBeacon) {
        try {
          var blob = new Blob([], { type: 'text/plain' });
          navigator.sendBeacon(url, blob);
        } catch (e) {}
      }

      try {
        fetch(url, { method: 'GET', mode: 'no-cors', keepalive: true, credentials: 'omit' }).catch(function () {});
      } catch (e) {}

      var img = new Image(1, 1);
      img.referrerPolicy = 'strict-origin-when-cross-origin';
      img.src = url;
      window.__wptpLastTrackingPixel = img;
    } catch (e) {}
  }

  try {
    var expectedSource = String(PRTDFTTracker.utmSource || '').toLowerCase();
    var legacySource = String(PRTDFTTracker.legacySource || '').toLowerCase();
    var currentSource = String(readParam('utm_source') || '').toLowerCase();

    if (currentSource && (currentSource === expectedSource || currentSource === legacySource)) {
      setCookie('tpz_last_source', currentSource, 86400);
    } else {
      currentSource = String(getCookie('tpz_last_source') || '').toLowerCase();
    }

    if (!currentSource || (currentSource !== expectedSource && currentSource !== legacySource)) return;

    var baseProductId = parseInt(PRTDFTTracker.productId || 0, 10);
    var variantId = readVariantId();
    var trackedId = variantId > 0 ? variantId : baseProductId;
    if (trackedId <= 0) return;

    var payload = {
      shop_id: PRTDFTTracker.shopId || '',
      product_id: baseProductId > 0 ? baseProductId : trackedId,
      variant_id: variantId > 0 ? variantId : 0,
      collection_id: parseInt(PRTDFTTracker.collectionId || 0, 10) || 0,
      brand: PRTDFTTracker.brand || '',
      handle: PRTDFTTracker.handle || '',
      title: PRTDFTTracker.title || '',
      variant_title: PRTDFTTracker.variantTitle || '',
      image: PRTDFTTracker.image || '',
      utm_source: currentSource === expectedSource ? PRTDFTTracker.utmSource : PRTDFTTracker.legacySource,
      page_url: window.location.href,
      referrer: document.referrer || '',
      user_agent: navigator.userAgent || ''
    };

    if (payload.product_id === 0 && payload.variant_id > 0) payload.product_id = payload.variant_id;
    if (!payload.shop_id || !payload.utm_source || payload.product_id <= 0) return;

    var ttl = parseInt(PRTDFTTracker.windowSeconds || 1800, 10);
    if (ttl <= 0) ttl = 1800;

    var nowTs = Math.floor(Date.now() / 1000);
    var cookieKey = 'tpz_bill_' + payload.shop_id + '_' + trackedId + '_ts';
    var lastTs = parseInt(getCookie(cookieKey) || '0', 10);
    if (lastTs > 0 && (lastTs + ttl) >= nowTs) return;

    setCookie(cookieKey, String(nowTs), ttl);
    sendTrackingRequest(PRTDFTTracker.endpoint, payload);
  } catch (e) {}
})();
