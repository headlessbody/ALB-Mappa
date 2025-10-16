(function(){
  function parseNum(v){ var n = parseFloat(v); return isNaN(n)? null : n; }
  function setLatLngInputs(latInput, lngInput, lat, lng){
    if(latInput) latInput.value = lat.toFixed(6);
    if(lngInput) lngInput.value = lng.toFixed(6);
    latInput && latInput.dispatchEvent(new Event('change'));
    lngInput && lngInput.dispatchEvent(new Event('change'));
  }
  function initAdminMap(){
    if(!window.L) return;
    var mapEl = document.getElementById('am_admin_map');
    if(!mapEl) return;

    var latInput = document.getElementById('am_lat');
    var lngInput = document.getElementById('am_lng');
    var addressInput = document.getElementById('am_address');
    var geolocBtn = document.getElementById('am_use_my_location');

    var center = (window.AM_ADMIN_MAP && window.AM_ADMIN_MAP.config && window.AM_ADMIN_MAP.config.defaultCenter) || [45.08722, 7.70675];
    var zoom = (window.AM_ADMIN_MAP && window.AM_ADMIN_MAP.config && window.AM_ADMIN_MAP.config.defaultZoom) || 15;

    var lat = latInput ? parseNum(latInput.value) : null;
    var lng = lngInput ? parseNum(lngInput.value) : null;
    if(lat !== null && lng !== null){ center = [lat, lng]; }

    var map = L.map(mapEl).setView(center, zoom);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    var marker = L.marker(center, { draggable: true }).addTo(map);

    function moveMarker(lat, lng, setView){
      marker.setLatLng([lat, lng]);
      setLatLngInputs(latInput, lngInput, lat, lng);
      if(setView){ map.setView([lat, lng], Math.max(map.getZoom(), 16)); }
    }

    // Map click to set position
    map.on('click', function(e){
      moveMarker(e.latlng.lat, e.latlng.lng, true);
    });

    // Drag marker to update inputs
    marker.on('dragend', function(){
      var p = marker.getLatLng();
      moveMarker(p.lat, p.lng, false);
    });

    // Manual typing in lat/lng updates marker
    function watchInput(inp){ if(!inp) return; inp.addEventListener('change', function(){
      var la = parseNum(latInput.value), ln = parseNum(lngInput.value);
      if(la !== null && ln !== null){ moveMarker(la, ln, true); }
    }); }
    watchInput(latInput); watchInput(lngInput);

    // Geolocate
    if(geolocBtn){ geolocBtn.addEventListener('click', function(){
      if(navigator.geolocation){
        navigator.geolocation.getCurrentPosition(function(pos){
          moveMarker(pos.coords.latitude, pos.coords.longitude, true);
        }, function(){
          alert((window.AM_ADMIN_MAP && AM_ADMIN_MAP.i18n && AM_ADMIN_MAP.i18n.geoloc_error) || 'Geolocalizzazione non disponibile');
        }, { enableHighAccuracy:true, timeout:8000 });
      }
    }); }

    // Address search
    function setupGoogleAutocomplete(){
      try{
        if(!window.google || !google.maps || !google.maps.places || !addressInput) return false;
        var ac = new google.maps.places.Autocomplete(addressInput, { fields: ['geometry', 'name', 'formatted_address'] });
        ac.addListener('place_changed', function(){
          var place = ac.getPlace();
          if(place && place.geometry && place.geometry.location){
            var lat = place.geometry.location.lat();
            var lng = place.geometry.location.lng();
            moveMarker(lat, lng, true);
          }
        });
        return true;
      } catch(e){ return false; }
    }

    function setupNominatimSearch(){
      if(!addressInput) return;
      addressInput.addEventListener('keydown', function(ev){
        if(ev.key === 'Enter'){
          ev.preventDefault();
          var q = addressInput.value.trim();
          if(!q) return;
          var url = (AM_ADMIN_MAP && AM_ADMIN_MAP.config && AM_ADMIN_MAP.config.nominatimUrl) || 'https://nominatim.openstreetmap.org/search';
          var full = url + '?format=json&q=' + encodeURIComponent(q) + '&limit=1&addressdetails=0';
          fetch(full, { headers: { 'Accept': 'application/json' } })
            .then(function(r){ return r.json(); })
            .then(function(list){
              if(list && list.length){
                var item = list[0];
                var lat = parseFloat(item.lat), lng = parseFloat(item.lon);
                if(!isNaN(lat) && !isNaN(lng)){
                  moveMarker(lat, lng, true);
                }
              }
            })
            .catch(function(){});
        }
      });
    }

    if(!setupGoogleAutocomplete()){
      setupNominatimSearch();
    }
  }

  function initTermMedia(){
    // Attach media uploader for taxonomy marker icon field
    if(!window.jQuery) return;
    var $ = window.jQuery;
    $(document).on('click', '.am-marker-icon-upload', function(e){
      e.preventDefault();
      var $input = $('#am_marker_icon');
      if(typeof wp === 'undefined' || !wp.media){ return; }
      var frame = wp.media({ title: 'Seleziona icona marker', button: { text: 'Usa questa immagine' }, multiple: false });
      frame.on('select', function(){
        var attachment = frame.state().get('selection').first().toJSON();
        if($input.length){ $input.val(attachment.url).trigger('change'); }
      });
      frame.open();
    });
  }

  function initSettingsMedia(){
    if(!window.jQuery) return;
    var $ = window.jQuery;
    $(document).on('click', '.am-image-upload', function(e){
      e.preventDefault();
      var targetSel = $(this).attr('data-target');
      var $input = targetSel ? $(targetSel) : null;
      if(!$input || !$input.length) return;
      if(typeof wp === 'undefined' || !wp.media){ return; }
      var frame = wp.media({ title: 'Seleziona immagine', button: { text: 'Usa questa immagine' }, multiple: false });
      frame.on('select', function(){
        var attachment = frame.state().get('selection').first().toJSON();
        $input.val(attachment.url).trigger('change');
      });
      frame.open();
    });
  }

  function boot(){
    if(document.readyState === 'loading'){
      document.addEventListener('DOMContentLoaded', initAdminMap);
      document.addEventListener('DOMContentLoaded', initTermMedia);
      document.addEventListener('DOMContentLoaded', initSettingsMedia);
    } else { initAdminMap(); initTermMedia(); initSettingsMedia(); }
  }
  boot();
})();