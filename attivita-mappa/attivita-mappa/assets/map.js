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

    if(item.permalink){ meta += '<a class="'+buttonClasses+'" href="'+item.permalink+'" style="'+buttonInlineStyle+'">'+i18n.more+'</a>'; }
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

  function initMap(ctx){
    var mapEl = document.getElementById(ctx.id);
    if(!mapEl || !window.L || !window.AM_MAP_DATA){ return; }
    var data = window.AM_MAP_DATA;

    // Ensure container is positioned to allow overlays
    if(!mapEl.style.position){ mapEl.style.position = 'relative'; }

    var map = L.map(mapEl, { closePopupOnClick: false }).setView(data.config.defaultCenter, data.config.zoom);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    // Default touch interactions enabled (one-finger pan allowed)

    // Prepare overlays
    var overlay = document.createElement('div');
    overlay.className = 'am-noresults-overlay';
    overlay.style.display = 'none';
    overlay.textContent = (data.i18n && data.i18n.no_results) || 'Nessuna attività trovata';
    mapEl.appendChild(overlay);

    // Activity modal (mobile full-screen)
    var activityModal = null;
    function isMobile(){ try { return window.matchMedia && window.matchMedia('(max-width: 767px)').matches; } catch(e){ return (window.innerWidth||0) <= 767; }
    }
    function ensureActivityModal(){
      if(activityModal) return activityModal;
      activityModal = document.createElement('div');
      activityModal.className = 'am-activity-modal';
      activityModal.setAttribute('role', 'dialog');
      activityModal.setAttribute('aria-modal', 'true');
      activityModal.innerHTML = ''+
        '<div class="am-activity-modal-inner">'+
        '  <div class="am-activity-modal-header">'+
        '    <a class="am-activity-modal-logo" href="#" target="_blank" rel="noopener" style="display:none"><img alt=""/></a>'+
        '    <h3 class="am-activity-modal-title"></h3>'+
        '    <button type="button" class="am-activity-modal-close" aria-label="Close">✕</button>'+
        '  </div>'+ 
        '  <div class="am-activity-modal-body">'+
        '    <iframe class="am-activity-frame" loading="lazy"></iframe>'+
        '  </div>'+
        '</div>';
      document.body.appendChild(activityModal);
      function closeActivityModal(){
        if(activityModal){ activityModal.classList.remove('is-active'); }
        try{ document.documentElement.classList.remove('am-modal-open'); document.body.classList.remove('am-modal-open'); }catch(_){ }
      }
      // Populate header logo/link from settings
      try{
        var logo = activityModal.querySelector('.am-activity-modal-logo');
        var img = logo ? logo.querySelector('img') : null;
        var mh = (data.config && data.config.modalHeader) ? data.config.modalHeader : {};
        if(logo && (mh.img || mh.link)){
          if(mh.img && img){ img.src = mh.img; img.alt = ''; }
          if(mh.link){ logo.href = mh.link; logo.target = '_blank'; logo.rel = 'noopener'; }
          logo.style.display = 'inline-flex';
        }
      }catch(_){ }
      var btn = activityModal.querySelector('.am-activity-modal-close');
      btn && btn.addEventListener('click', function(){ closeActivityModal(); });
      // Close on ESC
      activityModal.addEventListener('keydown', function(e){ if((e.key||'')==='Escape'){ closeActivityModal(); } });
      return activityModal;
    }
    function openActivityModal(item){
      var m = ensureActivityModal();
      try{
        var t = m.querySelector('.am-activity-modal-title');
        if(t) t.textContent = item && item.title ? item.title : '';
        var f = m.querySelector('.am-activity-frame');
        if(f && item && item.permalink){
          try{
            var url = new URL(item.permalink, window.location.origin);
            url.searchParams.set('am_embed','1');
            f.src = url.toString();
          }catch(e){
            var sep = (item.permalink.indexOf('?') === -1) ? '?' : '&';
            f.src = item.permalink + sep + 'am_embed=1';
          }
        }
        m.classList.add('is-active');
        try{ document.documentElement.classList.add('am-modal-open'); document.body.classList.add('am-modal-open'); }catch(_){ }
        // Focus for ESC handling
        try{ m.focus(); }catch(_){ }
      }catch(_){ }
    }

    // Debug panel and instrumentation (mobile tap issues)
    var DEBUG = (String(location.hash || '').indexOf('amdebug') !== -1) || (window.AM_DEBUG === true);
    var __amDbgPanel = null;
    function __amDbg(){
      if(!DEBUG) return;
      if(!__amDbgPanel){
        __amDbgPanel = document.createElement('div');
        __amDbgPanel.className = 'am-debug-panel';
        __amDbgPanel.setAttribute('aria-live','polite');
        __amDbgPanel.style.cssText = 'position:absolute;left:6px;bottom:6px;right:6px;max-height:40%;overflow:auto;background:rgba(0,0,0,0.7);color:#0f0;font:12px/1.35 monospace;z-index:99999;border-radius:6px;padding:6px;pointer-events:none;';
        mapEl.appendChild(__amDbgPanel);
      }
      var args = Array.prototype.slice.call(arguments).map(function(a){
        if(a && a.target){
          try { return a.type + ' <- ' + (a.target.tagName||'') + '#' + (a.target.id||'') + '.' + (a.target.className||''); } catch(e){ return String(a); }
        }
        if(typeof a === 'object'){ try { return JSON.stringify(a); } catch(e){ return String(a); } }
        return String(a);
      });
      var line = document.createElement('div');
      line.textContent = '['+new Date().toISOString().substr(11,8)+'] ' + args.join(' ');
      __amDbgPanel.appendChild(line);
      // Trim lines
      var max = 200; if(__amDbgPanel.childNodes.length > max){ __amDbgPanel.removeChild(__amDbgPanel.firstChild); }
      __amDbgPanel.scrollTop = __amDbgPanel.scrollHeight;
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
      // Visual ping for taps/clicks
      function __amPing(ev){
        try{
          var pt = ev.touches && ev.touches[0] ? ev.touches[0] : (ev.changedTouches && ev.changedTouches[0] ? ev.changedTouches[0] : ev);
          var d = document.createElement('div');
          d.style.cssText = 'position:absolute;width:24px;height:24px;margin:-12px 0 0 -12px;border:2px solid #0f0;border-radius:50%;pointer-events:none;opacity:0.9;transition:transform .5s ease, opacity .5s ease;z-index:100000';
          var rect = mapEl.getBoundingClientRect();
          d.style.left = (pt.clientX - rect.left) + 'px';
          d.style.top = (pt.clientY - rect.top) + 'px';
          mapEl.appendChild(d);
          requestAnimationFrame(function(){ d.style.transform='scale(1.8)'; d.style.opacity='0'; });
          setTimeout(function(){ if(d.parentNode) d.parentNode.removeChild(d); }, 600);
        }catch(e){}
      }
      // Capture events on the map element (capture phase)
      ;['touchstart','touchend','pointerdown','pointerup','click','tap'].forEach(function(type){
        mapEl.addEventListener(type, function(ev){
          __amDbg('mapEl', type, ev);
          if(type==='tap' || type==='click' || type==='touchend'){
            __amPing(ev);
            try{
              var pt = ev.touches && ev.touches[0] ? ev.touches[0] : (ev.changedTouches && ev.changedTouches[0] ? ev.changedTouches[0] : ev);
              var el = document.elementFromPoint(pt.clientX, pt.clientY);
              var chain = [];
              var i=0; while(el && i<6){ chain.push((el.tagName||'')+'#'+(el.id||'')+'.'+(el.className||'')); el = el.parentNode; i++; }
              __amDbg('hit', (chain&&chain[0])||'none', 'chain:', chain);
            }catch(e){ __amDbg('hit-err', e && e.message); }
          }
        }, true);
      });
      // Overlay events
      ;['touchstart','touchend','pointerdown','pointerup','click','tap'].forEach(function(type){
        overlay.addEventListener(type, function(ev){ __amDbg('overlay', type, ev); }, true);
      });
      // Marker pane events
      try{
        var panes = map.getPanes();
        if(panes && panes.markerPane){
          ;['touchstart','touchend','pointerdown','pointerup','click','tap'].forEach(function(type){
            panes.markerPane.addEventListener(type, function(ev){ __amDbg('markerPane', type, ev); }, true);
          });
        }
      }catch(e){}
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
      var m = L.marker([item.lat, item.lng], markerOpts);
      m.bindPopup(buildPopup(item, data.i18n), { minWidth: 600, maxWidth: 700, autoPan: true, className: 'am-leaflet-popup' });
      // Improve mobile responsiveness: ensure touch/click opens popup reliably
      try {
        var __amOpenPopup = function(){
          try{
            if(DEBUG){ __amDbg('openPopup for marker', String(item.id)); }
            if(isMobile() && item && item.permalink){
              if(DEBUG){ __amDbg('openActivityModal for', String(item.id)); }
              openActivityModal(item);
            } else {
              this.openPopup();
            }
          }catch(err){ if(DEBUG){ __amDbg('openPopup error', err && err.message); } }
        };
        // Mouse/click fallback (desktop)
        m.on('click', function(e){
          if(DEBUG){ __amDbg('marker', String(item.id), 'click'); }
          __amOpenPopup.call(this);
        });
        // Leaflet 'tap' event (mobile synthetic tap)
        m.on('tap', function(e){
          if(DEBUG){ __amDbg('marker', String(item.id), 'tap'); }
          __amOpenPopup.call(this);
        });
        // Touch devices (older browsers)
        m.on('touchstart', function(e){ if(DEBUG){ __amDbg('marker', String(item.id), 'touchstart'); } });
        m.on('touchend', function(e){
          if(DEBUG){ __amDbg('marker', String(item.id), 'touchend'); }
          __amOpenPopup.call(this);
        });
        // Pointer Events (modern mobile browsers)
        m.on('pointerdown', function(e){ if(DEBUG){ __amDbg('marker', String(item.id), 'pointerdown pointerType='+(e && e.pointerType)); } });
        m.on('pointerup', function(e){
          if(DEBUG){ __amDbg('marker', String(item.id), 'pointerup pointerType='+(e && e.pointerType)); }
          __amOpenPopup.call(this);
        });
      } catch(_){}
      var entry = { marker: m, item: item };
      store.push(entry);
      idIndex[String(item.id)] = entry;
      cluster.addLayer(m);
    });

    map.addLayer(cluster);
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
        cluster.clearLayers();
        var filtered = [];
        store.forEach(function(entry){
          if(!selected){
            filtered.push(entry.marker);
            return;
          }
          var hasCat = (entry.item.categories || []).some(function(c){
            var cid = (typeof c.term_id !== 'undefined') ? String(c.term_id) : (c.id ? String(c.id) : '');
            return cid === selected;
          });
          if(hasCat){ filtered.push(entry.marker); }
        });
        filtered.forEach(function(m){ cluster.addLayer(m); });
        if(filtered.length){
          try { map.fitBounds(cluster.getBounds(), { padding:[30,30] }); } catch(e) {}
        } else {
          // No results: show overlay
          showOverlay();
          // Keep view as-is to avoid jarring jumps
        }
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
        if(ids.length === 0){
          if(options.noResults){
            // No results for a non-empty query: show overlay and keep empty
            showOverlay();
          } else {
            // Clear filter: show all markers
            store.forEach(function(entry){ added.push(entry.marker); });
          }
        } else {
          var idset = {};
          ids.forEach(function(id){ idset[String(id)] = true; });
          store.forEach(function(entry){ if(idset[String(entry.item.id)]){ added.push(entry.marker); } });
        }
      } else {
        // ids not provided: show all
        store.forEach(function(entry){ added.push(entry.marker); });
      }
      added.forEach(function(m){ cluster.addLayer(m); });
      if(added.length){
        try { map.fitBounds(cluster.getBounds(), { padding:[30,30] }); } catch(e) {}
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

    // External filter by category slug (from [attivita_categorie] shortcode)
    window.addEventListener('AM_FILTER_CATEGORY', function(e){
      var d = e.detail || {};
      var slug = (d && d.slug != null) ? String(d.slug) : '';
      hideOverlay();
      cluster.clearLayers();
      var added = [];
      store.forEach(function(entry){
        if(!slug){ added.push(entry.marker); return; }
        var has = (entry.item.categories || []).some(function(c){ return c && String(c.slug || '') === slug; });
        if(has){ added.push(entry.marker); }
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
          entry.marker.openPopup();
        });
      } catch(err){
        // Fallback: just set view and open popup
        try {
          var ll2 = entry.marker.getLatLng();
          map.setView(ll2, Math.max(map.getZoom(), 17), { animate: true });
          entry.marker.openPopup();
        } catch(_){}
      }
      // Reset category select to all when focusing a specific marker
      if(select){ select.value=''; }
    });

    // Open activity (modal on mobile, popup on desktop) from external search
    window.addEventListener('AM_OPEN_ACTIVITY', function(e){
      var d = e.detail || {};
      var id = d && (d.id != null) ? String(d.id) : '';
      if(!id) return;
      var entry = idIndex[id];
      if(!entry) return;
      hideOverlay();
      if(isMobile()){
        // Center map in background on the selected marker
        try { var ll = entry.marker.getLatLng(); map.setView(ll, Math.max(map.getZoom(), 17), { animate: true }); } catch(_){ }
        // Open mobile modal with embedded content
        openActivityModal(entry.item);
      } else {
        // Desktop fallback: open popup
        try {
          zoomToShowLayerCompat(entry.marker, function(){ entry.marker.openPopup(); });
        } catch(_){ try{ entry.marker.openPopup(); }catch(__){} }
      }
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
