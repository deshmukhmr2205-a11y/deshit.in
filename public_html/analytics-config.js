/**
 * DeshIT Marketing & Analytics Configuration
 * ---------------------------------------------------------------------
 * Config-driven, non-blocking (async) loader for GA4, GTM, and AdSense.
 * Set `enabled: true` and provide valid IDs to activate.
 * Never store private API secrets or credentials in this client file.
 */
(function () {
  'use strict';

  var MARKETING_CONFIG = {
    enabled: false,
    ga4MeasurementId: '',   // Example: 'G-XXXXXXXXXX'
    gtmContainerId: '',     // Example: 'GTM-XXXXXXX'
    adsensePublisherId: ''  // Example: 'ca-pub-0000000000000000'
  };

  if (!MARKETING_CONFIG.enabled) {
    return;
  }

  function injectAsyncScript(src, attrs) {
    var script = document.createElement('script');
    script.async = true;
    script.src = src;
    if (attrs) {
      Object.keys(attrs).forEach(function (key) {
        script.setAttribute(key, attrs[key]);
      });
    }
    document.head.appendChild(script);
  }

  // Google Analytics 4 (GA4)
  if (/^G-[A-Z0-9]{4,16}$/.test(MARKETING_CONFIG.ga4MeasurementId)) {
    window.dataLayer = window.dataLayer || [];
    window.gtag = function () {
      window.dataLayer.push(arguments);
    };
    window.gtag('js', new Date());
    window.gtag('config', MARKETING_CONFIG.ga4MeasurementId, { anonymize_ip: true });
    injectAsyncScript(
      'https://www.googletagmanager.com/gtag/js?id=' +
        encodeURIComponent(MARKETING_CONFIG.ga4MeasurementId)
    );
  }

  // Google Tag Manager (GTM)
  if (/^GTM-[A-Z0-9]{4,16}$/.test(MARKETING_CONFIG.gtmContainerId)) {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ 'gtm.start': new Date().getTime(), event: 'gtm.js' });
    injectAsyncScript(
      'https://www.googletagmanager.com/gtm.js?id=' +
        encodeURIComponent(MARKETING_CONFIG.gtmContainerId)
    );
  }

  // Google AdSense
  if (/^ca-pub-\d{10,20}$/.test(MARKETING_CONFIG.adsensePublisherId)) {
    injectAsyncScript(
      'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' +
        encodeURIComponent(MARKETING_CONFIG.adsensePublisherId),
      { crossorigin: 'anonymous' }
    );
  }
})();
