(function () {
  'strict';
  const config = window.ANALYTICS_CONFIG || {};
  if (!config.siteKey || !config.endpoint) return;

  const KEY = 'analytics_visitor_id';
  const SID = 'analytics_session_id';
  const visitorId = localStorage.getItem(KEY) || crypto.randomUUID();
  const sessionId = sessionStorage.getItem(SID) || crypto.randomUUID();
  localStorage.setItem(KEY, visitorId);
  sessionStorage.setItem(SID, sessionId);

  function getParams() {
    const params = new URLSearchParams(location.search);
    const names = ['utm_source','utm_medium','utm_campaign','utm_term','gclid','gbraid','wbraid'];
    const result = {};
    names.forEach(name => { if (params.has(name)) result[name.replace('utm_','')] = params.get(name)?.slice(0,255); });
    return result;
  }

  function track(eventType = 'pageview') {
    const utm = getParams();
    const payload = {
      visitor_id: visitorId,
      session_id: sessionId,
      event_type: eventType,
      path: location.pathname + location.search,
      title: document.title,
      referrer: document.referrer,
      utm,
      device_class: matchMedia('(pointer: coarse)').matches ? 'mobile' : 'desktop',
      screen: {width:screen.width,height:screen.height}
    };

    fetch(config.endpoint, {
      method:'POST',
      headers:{'Content-Type':'application/json','X-Analytics-Key':config.siteKey},
      body:JSON.stringify(payload),
      keepalive:true
    }).catch(() => {});
  }

  window.Analytics = {track};
  document.addEventListener('DOMContentLoaded', () => track('pageview'));
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') track('visibility_hidden'); });
})();
