(function(){
  // Helper function to extract font family from Google Fonts URL
  function getFontFamilyFromUrl(url) {
    try {
      const urlObj = new URL(url);
      const familyParam = urlObj.searchParams.get('family');
      if (familyParam) {
        // Take the first font family if multiple are present
        const firstFamily = familyParam.split('&')[0];
        return firstFamily.split(':')[0].replace(/\+/g, ' ');
      }
    } catch (e) {
      // console.error("Invalid font URL:", url, e);
    }
    return '';
  }

  function inBounds(lat, lng, bounds){
    // Correzione qui: bounds.min[0] e bounds.max[0] per la latitudine
    // e bounds.min[1] e bounds.max[1] per la longitudine.
    return lat >= bounds.min[0] && lat <= bounds.max[0] && lng >= bounds.min[1] && lng <= bounds.max[1];
  }

  function buildPopup(item, i18n){
    var popupStyle = '';
    var fontFamily = '';

    if (item.popup_google_font_url) {
      fontFamily = getFontFamilyFromUrl(item.popup_google_font_url);
      if (fontFamily) {
        popupStyle += 'font-family: \'' + fontFamily + '\', sans-serif;';
      }
    }
    if (item.popup_bg_color) popupStyle += 'background-color:'+item.popup_bg_color+';';
    if (item.popup_text_color) popupStyle += 'color:'+item.popup_text_color+';';

    var html = '<div class="am-popup" style="' + popupStyle + '">';

    if(item.thumb){
      html += '<div class="am-popup-thumb"><img src="'+item.thumb+'" alt="'+(item.title||'')+'"/></div>';
    }
    html += '<div class="am-popup-body">';
    if(item.title){
      var titleStyle = '';
      if (item.popup_title_font_size) titleStyle += 'font-size:'+item.popup_title_font_size+'px;';
      html += '<h3 class="am-popup-title" style="'+titleStyle+'">'+item.title+'</h3>';
    }
    if(item.excerpt){
      var excerptStyle = '';
      if (item.popup_excerpt_font_size) excerptStyle += 'font-size:'+item.popup_excerpt_font_size+'px;';
      html += '<p class="am-popup-excerpt" style="'+excerptStyle+'">'+item.excerpt+'</p>';
    }
    var meta = '';
    
    var buttonClasses = 'am-btn' + (fontFamily ? ' am-font-applied' : '');
    var buttonInlineStyle = '';
    if (item.popup_button_bg_color) buttonInlineStyle += 'background-color:'+item.popup_button_bg_color+';';
    if (item.popup_button_text_color) buttonInlineStyle += 'color:'+item.popup_button_text_color+';';

    var hoverStyleId = '';
    // Se c'è uno stile hover, generiamo un blocco <style> interno al popup per gestirlo
    if (item.popup_button_hover_bg_color || item.popup_button_hover_text_color) {
      hoverStyleId = 'am-btn-hover-' + item.id;
      html += '<style>';
      html += '.am-popup .am-btn.'+hoverStyleId+':hover {';
      if (item.popup_button_hover_bg_color) html += 'background-color:'+item.popup_button_hover_bg_color+' !important;';
      if (item.popup_button_hover_text_color) html += 'color:'+item.popup_button_hover_text_color+' !important;';
      html += '}';
      html += '</style>';
      buttonClasses += ' ' + hoverStyleId; // Aggiungi la classe al tag <a>
    }

    // Applica gli stili e le classi ai pulsanti
    if(item.sito){ meta += '<a class="'+buttonClasses+'" target="_blank" rel="noopener" href="'+item.sito+'" style="'+buttonInlineStyle+'">'+i18n.open_website+'</a>'; }
    if(item.email){ meta += '<a class="'+buttonClasses+'" href="mailto:'+item.email+'" style="'+buttonInlineStyle+'">'+i18n.send_email+'</a>'; }
    if(item.phone){ meta += '<a class="'+buttonClasses+'" href="tel:'+item.phone+'" style="'+buttonInlineStyle+'">'+i18n.call+'</a>'; }

    // Pulsante Indicazioni (Google Maps)
    try {
      if(typeof item.lat === 'number' && typeof item.lng === 'number' && !isNaN(item.lat) && !isNaN(item.lng)){
        var dest = item.lat + ',' + item.lng;
        var gmapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(dest);
        meta += '<a class="'+buttonClasses+'" target="_blank" rel="noopener" href="'+gmapsUrl+'" style="'+buttonInlineStyle+'">'+(i18n.directions||'Indicazioni')+'</a>';
      }
    } catch(e) {}

    if(item.permalink){ meta += '<a class="'+buttonClasses+' am-btn-more" href="'+item.permalink+'" style="'+buttonInlineStyle+'">'+i18n.more+'</a>'; }
    if(meta){ html += '<div class="am-popup-actions">'+meta+'</div>'; }

    var socials = '';
    if(item.facebook){ socials += '<a target="_blank" rel="noopener" href="'+item.facebook+'">Facebook</a>'; }
    if(item.instagram){ socials += '<a target="_blank" rel="noopener" href="'+item.instagram+'">Instagram</a>'; }
    if(socials){ html += '<div class="am-popup-socials">'+socials+'</div>'; }

    if(item.categories && item.categories.length){
      var cats = item.categories.map(function(c){return c.name;}).join(', ');
      html += '<div class="am-popup-cats"><strong>'+i18n.categories+':</strong> '+cats+'</div>';
    }

    if(item.gallery && item.gallery.length){
      html += '<div class="am-popup-gallery">';
      item.gallery.forEach(function(url){ html += '<img src="'+url+'" alt=""/>'; });
      html += '</div>';
    }

    html += '</div></div>';
    return html;
  }

  function getRomeNowMinutes(){
    try{
      var fmt = new Intl.DateTimeFormat('it-IT',{hour:'2-digit',minute:'2-digit',hour12:false,timeZone:'Europe/Rome'});
      var parts = fmt.formatToParts(new Date());
      var hh = 0, mm = 0;
      parts.forEach(function(p){ if(p.type==='hour') hh=parseInt(p.value,10)||0; if(p.type==='minute') mm=parseInt(p.value,10)||0; });
      return hh*60 + mm;
    }catch(e){
      var d=new Date(); return d.getHours()*60 + d.getMinutes();
    }
  }
  function timeToMinutes(str){
    if(!str || typeof str!=='string') return null;
    var m = str.match(/^(\d{2}):(\d{2})$/);
    if(!m) return null; var h=parseInt(m[1],10), mi=parseInt(m[2],10); if(isNaN(h)||isNaN(mi)) return null; return h*60+mi;
  }
  function undefinedAsOpen(){
    try{ return !!(AM_MAP_DATA && AM_MAP_DATA.config && AM_MAP_DATA.config.hours && AM_MAP_DATA.config.hours.undefined_as_open); }catch(e){ return false; }
  }
  function isOpenNow(item, nowMin){
    try{
      var hours = item && item.hours; if(!hours) return undefinedAsOpen();
      // JS getDay(): 0 Sunday, 1 Monday...
      var d = new Date(); var fd = new Intl.DateTimeFormat('en-US',{weekday:'short',timeZone:'Europe/Rome'}).format(d).toLowerCase();
      var map = {mon:'mon',tue:'tue',wed:'wed',thu:'thu',fri:'fri',sat:'sat',sun:'sun'};
      var key = map[fd] || ['sun','mon','tue','wed','thu','fri','sat'][d.getDay()];
      var row = hours[key]; if(!row) return undefinedAsOpen();
      if(row.chiuso) return false;
      // Backward compatibility to map legacy keys into new ones
      if(row.morning_open==null && row.morning_from){ row.morning_open = row.morning_from; }
      if(row.morning_close==null && (row.morning_to || row.morning_from)){ row.morning_close = row.morning_to || '13:00'; }
      if(row.afternoon_open==null && (row.afternoon_from || row.afternoon_to)){ row.afternoon_open = row.afternoon_from || '13:00'; }
      if(row.afternoon_close==null && row.afternoon_to){ row.afternoon_close = row.afternoon_to; }
      var mo = timeToMinutes(row.morning_open);
      var mc = timeToMinutes(row.morning_close);
      var ao = timeToMinutes(row.afternoon_open);
      var ac = timeToMinutes(row.afternoon_close);
      if(row.continuato){
        if(mo==null || ac==null) return undefinedAsOpen();
        return nowMin >= mo && nowMin <= ac;
      }
      var haveAnyInterval = (mo!=null && mc!=null) || (ao!=null && ac!=null);
      if(!haveAnyInterval) return undefinedAsOpen();
      var open = false;
      if(mo!=null && mc!=null){ open = open || (nowMin >= mo && nowMin <= mc); }
      if(ao!=null && ac!=null){ open = open || (nowMin >= ao && nowMin <= ac); }
      return open;
    }catch(e){ return undefinedAsOpen(); }
  }
  function initMap(ctx){
    function isMobile(){
      try{ return window.matchMedia && window.matchMedia('(max-width: 767px)').matches; }catch(_){ return (window.innerWidth || 1024) < 768; }
    }
    function getModalEls(){
      var modal = document.getElementById('am-mobile-modal-' + ctx.id);
      if(!modal) return null;
      return {
        root: modal,
        overlay: modal.querySelector('.am-mobile-modal__overlay'),
        content: modal.querySelector('.am-mobile-modal__content'),
        body: modal.querySelector('.am-mobile-modal__body'),
        dirLink: modal.querySelector('.am-mobile-modal__directions'),
        closeBtns: modal.querySelectorAll('[data-am-modal-close]')
      };
    }
    function openMobileModalForItem(item){
      var els = getModalEls();
      if(!els) return false;
      try {
        // Apply header height in px (50–100)
        try {
          var root = els.root;
          if(root){
            var modalCfg = (AM_MAP_DATA && AM_MAP_DATA.config && AM_MAP_DATA.config.modal) || {};
            var px = parseInt(modalCfg.header_height, 10);
            if(isNaN(px) || px < 50) px = 50; if(px > 100) px = 100;
            root.style.setProperty('--am-modal-header-h', (px + 'px'));
          }
        } catch(e){}
        // Build content: show the activity page inside an iframe (mobile small modal)
        if(els.body){
          els.body.innerHTML = '';
          var iframe = document.createElement('iframe');
          iframe.className = 'am-mobile-modal__iframe';
          iframe.setAttribute('title', (item && item.title) ? item.title : 'Dettaglio attività');
          iframe.setAttribute('loading', 'lazy');
          iframe.style.width = '100%';
          iframe.style.height = '100%';
          iframe.style.border = '0';
          iframe.src = (item && item.permalink) ? item.permalink : 'about:blank';
          els.body.appendChild(iframe);
        }
        // Directions button/link
        try {
          var modalCfg = (AM_MAP_DATA && AM_MAP_DATA.config && AM_MAP_DATA.config.modal) || {};
          if(els.dirLink){
            if(modalCfg.show_directions && typeof item.lat === 'number' && typeof item.lng === 'number' && !isNaN(item.lat) && !isNaN(item.lng)){
              var dest = item.lat + ',' + item.lng;
              var gmapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(dest);
              els.dirLink.href = gmapsUrl;
              els.dirLink.style.display = '';
              // Update label/icon if necessary
              var labelNode = els.dirLink.querySelector('.am-mobile-modal__directions-label');
              if(labelNode && modalCfg.directions_label){ labelNode.textContent = modalCfg.directions_label; }
            } else {
              els.dirLink.style.display = 'none';
            }
          }
        } catch(e){}
        // Show modal
        els.root.setAttribute('aria-hidden', 'false');
        document.body.classList.add('am-modal-open');
        // Focus for accessibility
        if(els.content){ try{ els.content.focus(); }catch(_){ } }
        return true;
      } catch(_){ return false; }
    }
    function closeMobileModal(){
      var els = getModalEls();
      if(!els) return;
      els.root.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('am-modal-open');
    }
    // Bind close handlers once
    (function bindModalHandlers(){
      var els = getModalEls();
      if(!els) return;
      (els.closeBtns || []).forEach(function(btn){ btn.addEventListener('click', closeMobileModal); });
      if(els.overlay){ els.overlay.addEventListener('click', closeMobileModal); }
      document.addEventListener('keydown', function(ev){ if(ev.key === 'Escape'){ closeMobileModal(); } });
    })();
    var mapEl = document.getElementById(ctx.id);
    if(!mapEl || !window.L || !window.AM_MAP_DATA){ return; }
    var data = window.AM_MAP_DATA;

    // Ensure container is positioned to allow overlays
    if(!mapEl.style.position){ mapEl.style.position = 'relative'; }

    var map = L.map(mapEl, { tap: true, closePopupOnClick: false, minZoom: 13, worldCopyJump: false }).setView(data.config.defaultCenter, data.config.zoom);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    // Limit the map to the city of Turin (Torino)
    try {
      var torinoBounds = L.latLngBounds([44.95, 7.50], [45.20, 7.90]); // SW, NE roughly covering Torino
      map.setMaxBounds(torinoBounds);
      // Increase viscosity to prevent dragging out of bounds
      map.options.maxBounds = torinoBounds;
      map.options.maxBoundsViscosity = 1.0;
      // If initial center is outside bounds (edge case), clamp it inside
      var c = map.getCenter();
      if (!torinoBounds.contains(c)) {
        var clampedLat = Math.min(Math.max(c.lat, torinoBounds.getSouth()), torinoBounds.getNorth());
        var clampedLng = Math.min(Math.max(c.lng, torinoBounds.getWest()), torinoBounds.getEast());
        map.setView([clampedLat, clampedLng], map.getZoom());
      }
    } catch(e) { /* no-op */ }

    // Desktop: clicking on the map should close any open marker popup
    try {
      map.on('click', function(ev){
        // Only on non-mobile screens; mobile uses a modal instead
        if(!isMobile()){
          try { map.closePopup(); } catch(e) {}
        }
      });
    } catch(e) {}

    // Default touch interactions enabled (one-finger pan allowed)

    // Prepare overlays
    var overlay = document.createElement('div');
    overlay.className = 'am-noresults-overlay';
    overlay.style.display = 'none';
    overlay.textContent = (data.i18n && data.i18n.no_results) || 'Nessuna attività trovata';
    mapEl.appendChild(overlay);

    // Debug panel and instrumentation (mobile tap issues)
    var DEBUG = (String(location.hash || '').indexOf('amdebug') !== -1) || (window.AM_DEBUG === true);
    var __amDbgPanel = null; // overlay inside map (non-interactive)
    var __amDbgBelowPanel = null; // below the map (as requested)
    function __amDbg(){
      if(!DEBUG) return;
      // Ensure overlay panel inside the map exists
      if(!__amDbgPanel){
        __amDbgPanel = document.createElement('div');
        __amDbgPanel.className = 'am-debug-panel';
        __amDbgPanel.setAttribute('aria-live','polite');
        __amDbgPanel.style.cssText = 'position:absolute;left:6px;bottom:6px;right:6px;max-height:40%;overflow:auto;background:rgba(0,0,0,0.7);color:#0f0;font:12px/1.35 monospace;z-index:99999;border-radius:6px;padding:6px;pointer-events:none;';
        mapEl.appendChild(__amDbgPanel);
      }
      // Ensure below-map panel exists (sibling right under the map)
      if(!__amDbgBelowPanel){
        __amDbgBelowPanel = document.createElement('div');
        __amDbgBelowPanel.className = 'am-debug-below';
        __amDbgBelowPanel.setAttribute('aria-live','polite');
        // insert after mapEl
        try{ mapEl.parentNode.insertBefore(__amDbgBelowPanel, mapEl.nextSibling); }catch(e){ mapEl.appendChild(__amDbgBelowPanel); }
      }
      var args = Array.prototype.slice.call(arguments).map(function(a){
        if(a && a.target){
          try { return a.type + ' <- ' + (a.target.tagName||'') + '#' + (a.target.id||'') + '.' + (a.target.className||''); } catch(e){ return String(a); }
        }
        if(typeof a === 'object'){ try { return JSON.stringify(a); } catch(e){ return String(a); } }
        return String(a);
      });
      var text = '['+new Date().toISOString().substr(11,8)+'] ' + args.join(' ');
      // Write to overlay panel
      var line1 = document.createElement('div');
      line1.textContent = text;
      __amDbgPanel.appendChild(line1);
      var max1 = 200; if(__amDbgPanel.childNodes.length > max1){ __amDbgPanel.removeChild(__amDbgPanel.firstChild); }
      __amDbgPanel.scrollTop = __amDbgPanel.scrollHeight;
      // Write to below-map panel
      var line2 = document.createElement('div');
      line2.textContent = text;
      __amDbgBelowPanel.appendChild(line2);
      var max2 = 500; if(__amDbgBelowPanel.childNodes.length > max2){ __amDbgBelowPanel.removeChild(__amDbgBelowPanel.firstChild); }
      __amDbgBelowPanel.scrollTop = __amDbgBelowPanel.scrollHeight;
      // Console
      try { console.log('[AMDBG]', args.join(' ')); } catch(_){ }
    }
    function __amLogStyles(el, label){
      if(!DEBUG || !el) return;
      try {
        var cs = window.getComputedStyle(el);
        __amDbg(label+': display='+cs.display+', visibility='+cs.visibility+', z-index='+cs.zIndex+', pointer-events='+cs.pointerEvents);
      } catch(e){ __amDbg('STYLE ERR', label, e && e.message); }
    }
    if(DEBUG){
      __amDbg('AM Debug ON. UA:', navigator.userAgent);
      __amDbg('Touch?', ('ontouchstart' in window), 'PointerEvents?', !!window.PointerEvent);
      __amLogStyles(overlay, 'overlay');
      // Log Leaflet panes styles when available
      try{
        var panes = map.getPanes();
        Object.keys(panes).forEach(function(k){ __amLogStyles(panes[k], 'pane:'+k); });
      } catch(e){}
      // Capture events on the map element (capture phase)
      ['touchstart','touchend','pointerdown','pointerup','click'].forEach(function(type){
        mapEl.addEventListener(type, function(ev){ __amDbg('mapEl', type, ev); }, true);
      });
      // Overlay events
      ['touchstart','touchend','pointerdown','pointerup','click'].forEach(function(type){
        overlay.addEventListener(type, function(ev){ __amDbg('overlay', type, ev); }, true);
      });
    }

    // Adjust map height so it never goes under the sticky footer
    (function(){
      var layout = mapEl.closest('.am-map-layout');
      var footer = document.querySelector('.am-sticky-footer');
      if(!layout) return;
      function setFooterVar(){
        try {
          var h = footer ? Math.round(footer.getBoundingClientRect().height) : 0;
          layout.style.setProperty('--am-footer-h', (h>0? h : 0) + 'px');
        } catch(e) {}
      }
      setFooterVar();
      window.addEventListener('resize', setFooterVar);
      // If a sticky footer exists and its content changes height (e.g., responsive), observe it
      if(window.MutationObserver && footer){
        var mo = new MutationObserver(function(){ setFooterVar(); });
        mo.observe(footer, { childList:true, subtree:true, attributes:true });
      }
    })();

    // Prepare marker store and group (cluster or plain)
    var clusterCfg = (data.config && data.config.cluster) || { enabled: false, options: {} };
    var clusterOpts = (clusterCfg && clusterCfg.options) || {};
    var isClustering = !!(clusterCfg && clusterCfg.enabled);
    var cluster = null;
    if(isClustering && L.markerClusterGroup){
      var mcOpts = {
        spiderfyOnMaxZoom: (typeof clusterOpts.spiderfyOnMaxZoom === 'boolean') ? clusterOpts.spiderfyOnMaxZoom : true,
        showCoverageOnHover: (typeof clusterOpts.showCoverageOnHover === 'boolean') ? clusterOpts.showCoverageOnHover : false,
        zoomToBoundsOnClick: (typeof clusterOpts.zoomToBoundsOnClick === 'boolean') ? clusterOpts.zoomToBoundsOnClick : true
      };
      if(clusterOpts.disableClusteringAtZoom !== '' && clusterOpts.disableClusteringAtZoom != null){ mcOpts.disableClusteringAtZoom = parseInt(clusterOpts.disableClusteringAtZoom, 10); }
      if(clusterOpts.maxClusterRadius !== '' && clusterOpts.maxClusterRadius != null){ mcOpts.maxClusterRadius = parseInt(clusterOpts.maxClusterRadius, 10); }
      cluster = L.markerClusterGroup(mcOpts);
    } else {
      // Use a FeatureGroup to have getBounds/hasLayer like the cluster API
      cluster = L.featureGroup();
    }
    var store = [];
    var idIndex = {};
    function zoomToShowLayerCompat(layer, cb){
      if(isClustering && cluster && typeof cluster.zoomToShowLayer === 'function'){
        try { cluster.zoomToShowLayer(layer, cb); return; } catch(e){}
      }
      // No clustering: ensure marker is added and call callback
      try { if(cb) cb(); } catch(_){ }
    }

    (data.markers || []).forEach(function(item){
      if(typeof item.lat !== 'number' || typeof item.lng !== 'number') return;
      // Build custom icon per category if provided
      var icon = null;
      if(item.icon_url){
        try {
          icon = L.icon({
            iconUrl: item.icon_url,
            iconSize: [32, 32],
            iconAnchor: [16, 32],
            popupAnchor: [0, -28]
          });
        } catch(e) { icon = null; }
      }
      var markerOpts = icon ? { icon: icon } : {};
      // Ensure marker remains interactive under all themes/devices
      markerOpts.interactive = true;
      // Avoid event bubbling issues that may prevent direct marker interaction
      markerOpts.bubblingMouseEvents = false;
      var m = L.marker([item.lat, item.lng], markerOpts);
      // Responsive popup options: use smaller widths on mobile to avoid rendering issues on Android
      var vw = 0; try { vw = Math.max(document.documentElement.clientWidth || 0, window.innerWidth || 0); } catch(_) {}
      var mobile = isMobile();
      var popupOpts = { autoPan: true, className: 'am-leaflet-popup' };
      if (mobile) {
        var maxW = vw ? Math.max(280, Math.min(Math.floor(vw - 24), 480)) : 320;
        popupOpts.maxWidth = maxW;
        popupOpts.minWidth = Math.min(maxW, 320);
      } else {
        popupOpts.minWidth = 600;
        popupOpts.maxWidth = 700;
      }
      // Desktop: if a template is configured, start with a loading shell and replace on popupopen
      var tplCfg = (AM_MAP_DATA && AM_MAP_DATA.config && AM_MAP_DATA.config.desktop_popup_template) || {};
      var initialHtml = (mobile || !tplCfg || !tplCfg.id) ? buildPopup(item, data.i18n) : '<div class="am-popup am-popup--loading"><div class="am-popup-body"><p>...</p></div></div>';
      m.bindPopup(initialHtml, popupOpts);
      if(!mobile && tplCfg && tplCfg.id && tplCfg.endpoint){
        m.on('popupopen', function(ev){
          try{
            var url = tplCfg.endpoint + '?post_id=' + encodeURIComponent(String(item.id));
            fetch(url, { credentials: 'same-origin' })
              .then(function(res){
                try {
                  var ct = res.headers && res.headers.get ? (res.headers.get('content-type') || '') : '';
                  if (ct.indexOf('application/json') !== -1) { return res.json(); }
                } catch(_) {}
                return res.text();
              })
              .then(function(payload){
                var html = '';
                if (typeof payload === 'string') { html = payload; }
                else if (payload && typeof payload.html === 'string') { html = payload.html; }
                if(!html){ html = buildPopup(item, data.i18n); }
                if(ev && ev.popup && typeof ev.popup.setContent === 'function'){ ev.popup.setContent(html); }
              })
              .catch(function(){ if(ev && ev.popup && typeof ev.popup.setContent === 'function'){ ev.popup.setContent(buildPopup(item, data.i18n)); } });
          }catch(_){ if(ev && ev.popup && typeof ev.popup.setContent === 'function'){ ev.popup.setContent(buildPopup(item, data.i18n)); } }
        });
      }
      // Improve mobile responsiveness: ensure touch/click opens popup reliably
      try {
        var __amOpenForMarker = function(){
          try {
            if(DEBUG){ __amDbg('open for marker', String(item.id)); }
            if(isMobile()){
              openMobileModalForItem(item);
            } else {
              this.openPopup();
            }
          } catch(err){ if(DEBUG){ __amDbg('open error', err && err.message); } }
        };
        // Mouse/click fallback (desktop/mobile)
        m.on('click', function(e){
          if(DEBUG){ __amDbg('marker', String(item.id), 'click'); }
          try{
            if(window.L && L.DomEvent && typeof L.DomEvent.stop === 'function'){ L.DomEvent.stop(e); }
            if(e && e.originalEvent){ e.originalEvent.preventDefault && e.originalEvent.preventDefault(); e.originalEvent.stopPropagation && e.originalEvent.stopPropagation(); }
          }catch(_){ }
          __amOpenForMarker.call(this);
        });
        // Leaflet synthetic tap (mobile)
        if (m.on && typeof m.on === 'function'){
          m.on('tap', function(e){
            if(DEBUG){ __amDbg('marker', String(item.id), 'tap'); }
            try{
              if(window.L && L.DomEvent && typeof L.DomEvent.stop === 'function'){ L.DomEvent.stop(e); }
              if(e && e.originalEvent){ e.originalEvent.preventDefault && e.originalEvent.preventDefault(); e.originalEvent.stopPropagation && e.originalEvent.stopPropagation(); }
            }catch(_){ }
            __amOpenForMarker.call(this);
          });
        }
        // Touch devices (older browsers)
        m.on('touchstart', function(e){ if(DEBUG){ __amDbg('marker', String(item.id), 'touchstart'); } });
        m.on('touchend', function(e){
          if(DEBUG){ __amDbg('marker', String(item.id), 'touchend'); }
          try{
            if(window.L && L.DomEvent && typeof L.DomEvent.stop === 'function'){ L.DomEvent.stop(e); }
            if(e && e.originalEvent){ e.originalEvent.preventDefault && e.originalEvent.preventDefault(); e.originalEvent.stopPropagation && e.originalEvent.stopPropagation(); }
          }catch(_){ }
          __amOpenForMarker.call(this);
        });
        // Pointer Events (modern mobile browsers)
        m.on('pointerdown', function(e){ if(DEBUG){ __amDbg('marker', String(item.id), 'pointerdown pointerType='+(e && e.pointerType)); } });
        m.on('pointerup', function(e){
          if(DEBUG){ __amDbg('marker', String(item.id), 'pointerup pointerType='+(e && e.pointerType)); }
          try{
            if(window.L && L.DomEvent && typeof L.DomEvent.stop === 'function'){ L.DomEvent.stop(e); }
            if(e && e.originalEvent){ e.originalEvent.preventDefault && e.originalEvent.preventDefault(); e.originalEvent.stopPropagation && e.originalEvent.stopPropagation(); }
          }catch(_){ }
          __amOpenForMarker.call(this);
        });
      } catch(_){}
      var entry = { marker: m, item: item };
      store.push(entry);
      idIndex[String(item.id)] = entry;
      cluster.addLayer(m);
    });

    map.addLayer(cluster);

    // Debug: log stacking context and styles when a popup opens/closes
    if (DEBUG && map && typeof map.on === 'function'){
      map.on('popupopen', function(ev){
        try {
          __amDbg('popupopen');
          var panes = map.getPanes && map.getPanes();
          if(panes && panes.popupPane){ __amLogStyles(panes.popupPane, 'pane:popup'); }
          if(panes && panes.markerPane){ __amLogStyles(panes.markerPane, 'pane:marker'); }
          if(panes && panes.overlayPane){ __amLogStyles(panes.overlayPane, 'pane:overlay'); }
          if(panes && panes.mapPane){ __amLogStyles(panes.mapPane, 'pane:map'); }
          var popupEl = ev && ev.popup && ev.popup._container ? ev.popup._container : null;
          if(popupEl){ __amLogStyles(popupEl, 'popup:container'); }
          var body = document.body; if(body){ __amLogStyles(body, 'body'); }
          var parent = mapEl.parentElement; if(parent){ __amLogStyles(parent, 'mapParent'); }
        } catch(err){ __amDbg('popupopen dbg err', err && err.message); }
      });
      map.on('popupclose', function(){ __amDbg('popupclose'); });
    }

    if(data.markers && data.markers.length){
      try { map.fitBounds(cluster.getBounds(), { padding:[30,30] }); } catch(e) {}
    }

    function showOverlay(msg){
      overlay.textContent = msg || ((data.i18n && data.i18n.no_results) || 'Nessuna attività trovata');
      overlay.style.display = 'flex';
    }
    function hideOverlay(){ overlay.style.display = 'none'; }
    // Hide overlay on any click on the map or anywhere in the document
    mapEl.addEventListener('click', hideOverlay);
    document.addEventListener('click', hideOverlay);

    // Build category dropdown (under the map)
    var select = document.getElementById('am-cat-' + ctx.id);
    var activeCatFilter = '';
    var openNowCheckbox = document.querySelector('.am-open-now-checkbox[data-map-id="'+ctx.id+'"]');
    var openNowOnly = !!(openNowCheckbox && openNowCheckbox.checked);
    var lastIdFilter = null; // when not null, filter by IDs has precedence
    function itemPassesOpenNow(item){ if(!openNowOnly) return true; return isOpenNow(item, getRomeNowMinutes()); }
    if(select){
      // Collect unique categories from items
      var catMap = {};
      (data.markers || []).forEach(function(it){
        (it.categories || []).forEach(function(c){
          if(!c) return;
          var id = (typeof c.term_id !== 'undefined') ? String(c.term_id) : (c.id ? String(c.id) : null);
          if(!id) return;
          if(!catMap[id]){ catMap[id] = { id: id, name: c.name || ('#'+id) }; }
        });
      });
      // Populate options
      select.innerHTML = '';
      var optAll = document.createElement('option');
      optAll.value = '';
      optAll.textContent = data.i18n.all_categories || 'Tutte le categorie';
      select.appendChild(optAll);
      Object.keys(catMap).sort(function(a,b){
        return catMap[a].name.localeCompare(catMap[b].name);
      }).forEach(function(id){
        var opt = document.createElement('option');
        opt.value = id;
        opt.textContent = catMap[id].name;
        select.appendChild(opt);
      });

      function applyFilter(){
        hideOverlay();
        var selected = select.value;
        activeCatFilter = selected;
        lastIdFilter = null; // category filter in use
        cluster.clearLayers();
        var filtered = [];
        store.forEach(function(entry){
          if(selected){
            var hasCat = (entry.item.categories || []).some(function(c){
              var cid = (typeof c.term_id !== 'undefined') ? String(c.term_id) : (c.id ? String(c.id) : '');
              return cid === selected;
            });
            if(hasCat && itemPassesOpenNow(entry.item)) { filtered.push(entry.marker); }
          } else {
            if(itemPassesOpenNow(entry.item)) { filtered.push(entry.marker); }
          }
        });
        filtered.forEach(function(m){ cluster.addLayer(m); });
        if(filtered.length){
          try { map.fitBounds(cluster.getBounds(), { padding:[30,30] }); } catch(e) {}
        } else {
          // No results: show overlay
          showOverlay();
          // Keep view as-is to avoid jarring jumps
        }
        if(typeof renderVisibleList === 'function'){ renderVisibleList(); }
      }

      select.addEventListener('change', applyFilter);
    }

    // Sidebar: render list of activities currently visible in map bounds (ordered by proximity)
    var visEl = document.querySelector('.am-visible-list[data-map-id="'+ctx.id+'"]');
    function renderVisibleList(){
      if(!visEl) return;
      var center = map.getCenter();
      var bounds = map.getBounds();
      // collect entries that are currently in cluster and within bounds
      var items = [];
      store.forEach(function(entry){
        if(!cluster.hasLayer(entry.marker)) return;
        var ll = entry.marker.getLatLng();
        if(bounds.contains(ll)){
          var dist = map.distance(center, ll);
          var cat = (entry.item.categories && entry.item.categories.length) ? (entry.item.categories[0].name||'') : '';
          items.push({ id: entry.item.id, title: entry.item.title||'', cat: cat, dist: dist });
        }
      });
      items.sort(function(a,b){ return a.dist - b.dist; });
      // render
      var html = '';
      var showCat = !((select && select.value) || activeCatFilter);
      if(items.length){
        items.forEach(function(it){
          html += '<div class="am-visible-item" data-id="'+it.id+'">'
               +  '<span class="am-visible-title">'+it.title+'</span>'
               +  (showCat && it.cat ? ' <span class="am-visible-cat">'+it.cat+'</span>' : '')
               + '</div>';
        });
      } else {
        html = '<div class="am-visible-empty">'+((data.i18n && data.i18n.no_results) || 'Nessuna attività trovata')+'</div>';
      }
      visEl.innerHTML = html;
      // bind clicks
      visEl.querySelectorAll('.am-visible-item').forEach(function(node){
        node.addEventListener('click', function(){
          var id = this.getAttribute('data-id');
          try { window.dispatchEvent(new CustomEvent('AM_FOCUS_MARKER', { detail: { id: id } })); } catch(e){}
        });
      });
    }
    if(visEl){
      map.on('moveend zoomend', renderVisibleList);
      if(isClustering && cluster && cluster.on){
        cluster.on('animationend clusterclick', function(){ setTimeout(renderVisibleList, 50); });
      }
    }

    // External filter: by IDs from header search
    function filterByIds(ids, opts){
      var options = opts || {};
      hideOverlay();
      cluster.clearLayers();
      var added = [];
      if(Array.isArray(ids)){
        lastIdFilter = ids.slice();
        if(ids.length === 0){
          if(options.noResults){
            // No results for a non-empty query: show overlay and keep empty
            showOverlay();
          } else {
            // Clear filter: show all markers (respect open now)
            store.forEach(function(entry){ if(itemPassesOpenNow(entry.item)) added.push(entry.marker); });
          }
        } else {
          var idset = {};
          ids.forEach(function(id){ idset[String(id)] = true; });
          store.forEach(function(entry){ if(idset[String(entry.item.id)] && itemPassesOpenNow(entry.item)){ added.push(entry.marker); } });
        }
      } else {
        lastIdFilter = null;
        // ids not provided: show all (respect open now)
        store.forEach(function(entry){ if(itemPassesOpenNow(entry.item)) added.push(entry.marker); });
      }
      added.forEach(function(m){ cluster.addLayer(m); });
      if(added.length){
        try { map.fitBounds(cluster.getBounds(), { padding:[30,30] }); } catch(e) {}
      } else {
        showOverlay();
      }
      if(typeof renderVisibleList === 'function'){ renderVisibleList(); }
    }

    window.addEventListener('AM_FILTER_MARKERS', function(e){
      var d = e.detail || {};
      activeCatFilter = (d && d.cat != null) ? String(d.cat) : '';
      filterByIds(d.ids || [], { noResults: !!d.noResults });
      // reset category select to "all" when external filter is applied
      if(select){ select.value=''; }
      if(typeof renderVisibleList === 'function'){ renderVisibleList(); }
    });

    // Open now checkbox toggling
    if(openNowCheckbox){
      openNowCheckbox.addEventListener('change', function(){
        openNowOnly = !!this.checked;
        if(lastIdFilter !== null){ filterByIds(lastIdFilter); }
        else if(select){
          // re-apply category filter (or show all)
          if(typeof applyFilter === 'function'){ applyFilter(); }
          else { filterByIds(null); }
        } else {
          filterByIds(null);
        }
      });
    }

    // External filter by category slug (from [attivita_categorie] shortcode)
    window.addEventListener('AM_FILTER_CATEGORY', function(e){
      var d = e.detail || {};
      var slug = (d && d.slug != null) ? String(d.slug) : '';
      hideOverlay();
      cluster.clearLayers();
      lastIdFilter = null; // category-slug filter in use
      var added = [];
      store.forEach(function(entry){
        if(!slug){ if(itemPassesOpenNow(entry.item)) added.push(entry.marker); return; }
        var has = (entry.item.categories || []).some(function(c){ return c && String(c.slug || '') === slug; });
        if(has && itemPassesOpenNow(entry.item)){ added.push(entry.marker); }
      });
      added.forEach(function(m){ cluster.addLayer(m); });
      if(added.length){
        try { map.fitBounds(cluster.getBounds(), { padding:[30,30] }); } catch(e) {}
      } else {
        showOverlay();
      }
      // reset internal category select to "all"
      if(select){ select.value=''; }
      if(typeof renderVisibleList === 'function'){ renderVisibleList(); }
    });

    // Focus a specific marker by post ID, center map and open its popup
    window.addEventListener('AM_FOCUS_MARKER', function(e){
      var d = e.detail || {};
      var id = d && (d.id != null) ? String(d.id) : '';
      if(!id) return;
      var entry = idIndex[id];
      if(!entry) return;
      hideOverlay();
      activeCatFilter = '';
      // Ensure the marker is part of the current cluster layers
      if(!cluster.hasLayer(entry.marker)){
        cluster.addLayer(entry.marker);
      }
      try {
        zoomToShowLayerCompat(entry.marker, function(){
          var ll = entry.marker.getLatLng();
          map.setView(ll, Math.max(map.getZoom(), 17), { animate: true });
          if(isMobile()) { openMobileModalForItem(entry.item); } else { entry.marker.openPopup(); }
        });
      } catch(err){
        // Fallback: just set view and open popup
        try {
          var ll2 = entry.marker.getLatLng();
          map.setView(ll2, Math.max(map.getZoom(), 17), { animate: true });
          if(isMobile()) { openMobileModalForItem(entry.item); } else { entry.marker.openPopup(); }
        } catch(_){}
      }
      // Reset category select to all when focusing a specific marker
      if(select){ select.value=''; }
    });

    // Geolocation handling
    if(navigator.geolocation){
      navigator.geolocation.getCurrentPosition(function(pos){
        var lat = pos.coords.latitude;
        var lng = pos.coords.longitude;
        if(inBounds(lat, lng, data.config.bounds)){
          map.setView([lat, lng], Math.max(15, data.config.zoom||14));
        } else {
          // Outside neighborhood: frame the target bounds
          try { map.fitBounds([[data.config.bounds.min[0], data.config.bounds.min[1]], [data.config.bounds.max[0], data.config.bounds.max[1]]], { padding:[20,20] }); }
          catch(e){ map.setView(data.config.defaultCenter, data.config.zoom||14); }
        }
      }, function(err){
        // denied/unavailable: frame the target bounds
        try { map.fitBounds([[data.config.bounds.min[0], data.config.bounds.min[1]], [data.config.bounds.max[0], data.config.bounds.max[1]]], { padding:[20,20] }); }
        catch(e){ map.setView(data.config.defaultCenter, data.config.zoom||14); }
      }, { enableHighAccuracy: true, timeout: 8000, maximumAge: 0 });
    } else {
      // No geolocation support: frame the target bounds
      try { map.fitBounds([[data.config.bounds.min[0], data.config.bounds.min[1]], [data.config.bounds.max[0], data.config.bounds.max[1]]], { padding:[20,20] }); }
      catch(e){ map.setView(data.config.defaultCenter, data.config.zoom||14); }
    }

    if(visEl){ setTimeout(renderVisibleList, 150); }

  }

  function boot(){
    if(!window.AM_MAPS || !window.AM_MAPS.length) return;
    window.AM_MAPS.forEach(initMap);
  }

  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', boot);
  } else { boot(); }
})();
