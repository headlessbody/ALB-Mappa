(function(){
  function debounce(fn, wait){
    var t; return function(){ var ctx=this, args=arguments; clearTimeout(t); t=setTimeout(function(){ fn.apply(ctx,args); }, wait); };
  }

  function createContainer(input){
    var form = input.closest('form');
    var cont = form ? form.querySelector('.am-search-suggestions[data-input="'+input.id+'"]') : null;
    if(!cont){
      cont = document.createElement('div');
      cont.className = 'am-search-suggestions';
      cont.dataset.input = input.id;
      input.parentNode.insertBefore(cont, input.nextSibling);
    }
    return cont;
  }

  function renderSuggestions(cont, list){
    cont.innerHTML = '';
    if(!list || !list.length){ cont.style.display='none'; return; }
    var ul = document.createElement('ul');
    ul.className = 'am-sugg-list';
    list.forEach(function(item, idx){
      var li = document.createElement('li');
      li.className = 'am-sugg-item';
      li.setAttribute('data-index', String(idx));
      var cat = (item.categories && item.categories.length) ? item.categories[0].name : '';
      li.innerHTML = '<span class="am-sugg-title">'+(item.title||'')+'</span>' + (cat? ' <span class="am-sugg-cat">'+cat+'</span>' : '');
      li.addEventListener('mousedown', function(e){
        // mousedown to avoid blur before click
        e.preventDefault();
        // On mobile: ask map to open the activity modal for this item id
        try { window.dispatchEvent(new CustomEvent('AM_OPEN_ACTIVITY', { detail: { id: item.id } })); } catch(err){}
        // Also keep legacy focus behavior (centers marker) as fallback
        try { window.dispatchEvent(new CustomEvent('AM_FOCUS_MARKER', { detail: { id: item.id } })); } catch(err){}
        try {
          // Close any active search modal and clear suggestions
          document.querySelectorAll('.am-search-modal-overlay.is-active').forEach(function(m){
            m.classList.remove('is-active');
            m.setAttribute('aria-hidden','true');
          });
          // Hide suggestions dropdown and clear
          cont.style.display = 'none';
          cont.innerHTML = '';
          // Unlock any scroll lock applied by the search modal
          document.documentElement.style.overflow = '';
          document.body.style.overflow = '';
          // If there is a toggleable panel, collapse it
          var panel = form ? form.querySelector('.am-search-panel') : null;
          if(panel){ panel.style.display = 'none'; }
          // Clear the input for a cleaner UI on mobile
          if(input){ input.blur(); }
        } catch(err){}
      });
      ul.appendChild(li);
    });
    cont.appendChild(ul);
    cont.style.display='block';
  }

  function attach(input, catSelect){
    var endpoint = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.endpoint) || '';
    if(!endpoint) return;
    var form = input.closest('form');
    var panel = form ? form.querySelector('.am-search-panel') : null;
    var toggle = form ? form.querySelector('.am-search-toggle') : null;
    var cont = createContainer(input);
    var state = { list: [], active: -1 };
    var feedbackEl = form ? form.querySelector('.am-search-feedback') : null;
    var resultsEl = form ? form.querySelector('.am-search-results') : null;
    var resetBtn = form ? form.querySelector('.am-search-reset') : null;

    // Render header above results when a category filter is active
    function renderResultsHeader(catValue, count){
      if(!resultsEl) return;
      // remove any previous header
      var prev = resultsEl.querySelector('.am-results-header');
      if(prev && prev.parentNode){ prev.parentNode.removeChild(prev); }
      if(!catValue){ return; }
      var header = document.createElement('div');
      header.className = 'am-results-header';
      var clearBtn = document.createElement('button');
      clearBtn.type = 'button';
      clearBtn.className = 'am-clear-cat';
      clearBtn.textContent = 'Mostra tutte le categorie';
      clearBtn.addEventListener('click', function(){
        // reset category and show all
        if(catSelect){
          catSelect.value = '';
          try { catSelect.dispatchEvent(new Event('change', { bubbles: true })); } catch(_){
            var evt = document.createEvent && document.createEvent('HTMLEvents');
            if(evt){ evt.initEvent('change', true, false); catSelect.dispatchEvent(evt); }
          }
        }
        window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: '', cat: '' } }));
        if(feedbackEl){ feedbackEl.textContent=''; feedbackEl.classList.remove('is-empty'); }
        if(resultsEl){ resultsEl.innerHTML=''; }
      });
      // Resolve label robustly by matching option value
      var label = '';
      try {
        if(catSelect && typeof catValue === 'string'){
          var opts = Array.prototype.slice.call(catSelect.options || []);
          var match = opts.find(function(o){ return String(o.value) === String(catValue); });
          if(match){ label = (match.textContent || '').trim(); }
        } else if(catSelect){
          var opt = catSelect.options[catSelect.selectedIndex];
          if(opt){ label = (opt.textContent || '').trim(); }
        }
      } catch(e) {}
      var countEl = document.createElement('span');
      countEl.className = 'am-cat-count';
      var n = (typeof count === 'number') ? count : 0;
      countEl.textContent = (label ? label + ' ' : '') + '(' + n + ')';
      header.appendChild(clearBtn);
      header.appendChild(countEl);
      // Insert at the top of resultsEl
      if(resultsEl.firstChild){ resultsEl.insertBefore(header, resultsEl.firstChild); } else { resultsEl.appendChild(header); }
    }

    // Toggle open/close panel
    if(toggle && panel){
      toggle.addEventListener('click', function(e){
        e.preventDefault();
        var isHidden = panel.hasAttribute('hidden');
        if(isHidden){
          panel.removeAttribute('hidden');
          toggle.setAttribute('aria-expanded', 'true');
          setTimeout(function(){ input.focus(); }, 50);
        } else {
          panel.setAttribute('hidden', '');
          toggle.setAttribute('aria-expanded', 'false');
        }
      });
    }

    function setActive(i){
      state.active = i;
      var items = cont.querySelectorAll('.am-sugg-item');
      items.forEach(function(el, idx){ if(idx===i){ el.classList.add('active'); } else { el.classList.remove('active'); } });
    }

    function close(){ cont.style.display='none'; cont.innerHTML=''; state.list=[]; state.active=-1; }

    function renderResultsList(list){
      if(!resultsEl) return;
      resultsEl.innerHTML = '';
      if(!list || !list.length) return;
      var ul = document.createElement('ul');
      ul.className = 'am-results-list';
      list.forEach(function(item, idx){
        var li = document.createElement('li');
        li.className = 'am-result-item';
        var cat = (item.categories && item.categories.length) ? item.categories[0].name : '';
        li.innerHTML = '<span class="am-result-title">'+(item.title||'')+'</span>' + (cat? ' <span class="am-result-cat">'+cat+'</span>' : '');
        li.addEventListener('click', function(e){
          e.preventDefault();
          try { window.dispatchEvent(new CustomEvent('AM_FOCUS_MARKER', { detail: { id: item.id } })); } catch(err){}
          try {
            document.querySelectorAll('.am-search-modal-overlay.is-active').forEach(function(m){
              m.classList.remove('is-active');
              m.setAttribute('aria-hidden','true');
            });
            document.documentElement.style.overflow = '';
            document.body.style.overflow = '';
          } catch(err){}
        });
        ul.appendChild(li);
      });
      resultsEl.appendChild(ul);
    }

    var doSearch = debounce(function(){
      var q = input.value.trim();
      if(q.length < 2){ close(); return; }
      var url = endpoint + '?s=' + encodeURIComponent(q);
      var cat = catSelect && catSelect.value ? catSelect.value : '';
      if(cat){ url += '&cat=' + encodeURIComponent(cat); }
      fetch(url, { credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(json){ state.list = Array.isArray(json)? json : []; renderSuggestions(cont, state.list); setActive(-1); })
        .catch(function(){ close(); });
    }, 200);

    input.addEventListener('input', doSearch);
    input.addEventListener('input', function(){
      if(!input.value.trim()){
        if(feedbackEl){ feedbackEl.textContent=''; feedbackEl.classList.remove('is-empty'); }
        if(resultsEl){ resultsEl.innerHTML=''; }
      }
    });

    // Reset button: clear query and category, reset results and map filter
    if(resetBtn){ resetBtn.addEventListener('click', function(e){
      e.preventDefault();
      // 1) Clear input text (free text field)
      try { input.value = ''; } catch(err){}
      // 2) Reset category dropdown to "Tutte le categorie" (empty value) and notify listeners
      try {
        if(catSelect){
          catSelect.value = '';
          try { catSelect.dispatchEvent(new Event('change', { bubbles: true })); } catch(_){
            // Fallback for older browsers
            var evt = document.createEvent && document.createEvent('HTMLEvents');
            if(evt){ evt.initEvent('change', true, false); catSelect.dispatchEvent(evt); }
          }
        }
      } catch(err){}
      // 3) Clear feedback, results list, and any results header
      if(feedbackEl){ feedbackEl.textContent=''; feedbackEl.classList.remove('is-empty'); }
      if(resultsEl){ resultsEl.innerHTML=''; }
      renderResultsHeader('', 0); // this will also remove previous header, if any
      // 4) Close suggestions dropdown
      close();
      // 5) Tell the map to show all markers again
      try { window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: '', cat: '' } })); } catch(err){}
    }); }
    input.addEventListener('keydown', function(e){
      var items = cont.querySelectorAll('.am-sugg-item');
      var max = items.length - 1;
      if(e.key === 'ArrowDown'){
        e.preventDefault(); if(max<0) return; var i = state.active + 1; if(i>max) i=0; setActive(i);
      } else if(e.key === 'ArrowUp'){
        e.preventDefault(); if(max<0) return; var i = state.active - 1; if(i<0) i=max; setActive(i);
      } else if(e.key === 'Enter'){
        if(state.active >= 0 && state.active <= max){
          e.preventDefault();
          var item = state.list[state.active];
          if(item){
            try { window.dispatchEvent(new CustomEvent('AM_FOCUS_MARKER', { detail: { id: item.id } })); } catch(err){}
            try {
              document.querySelectorAll('.am-search-modal-overlay.is-active').forEach(function(m){
                m.classList.remove('is-active');
                m.setAttribute('aria-hidden','true');
              });
              document.documentElement.style.overflow = '';
              document.body.style.overflow = '';
            } catch(err){}
          }
        }
      } else if(e.key === 'Escape'){
        close();
      }
    });

    // Intercept form submit to filter map markers instead of navigating
    if(form){
      form.addEventListener('submit', function(ev){
        ev.preventDefault();
        var q = input.value.trim();
        var cat = catSelect && catSelect.value ? catSelect.value : '';
        if(!q){
          // If no query but a category is selected, perform category-only search
          if(cat){
            if(resultsEl){ resultsEl.innerHTML=''; }
            if(feedbackEl){
              var searchingTxt2 = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.searching) || 'Ricerca…';
              feedbackEl.textContent = searchingTxt2;
              feedbackEl.classList.remove('is-empty');
            }
            var url2 = endpoint + '?limit=50&cat=' + encodeURIComponent(cat);
            fetch(url2, { credentials: 'same-origin' })
              .then(function(r){ return r.json(); })
              .then(function(json){
                var list2 = Array.isArray(json) ? json : [];
                var ids2 = list2.map(function(it){ return it.id; });
                var noResults2 = (ids2.length === 0);
                window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: ids2, s: '', cat: cat, noResults: noResults2 } }));
                if(noResults2){
                  if(feedbackEl){
                    var noTxt2 = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.no_results) || 'Nessun risultato';
                    feedbackEl.textContent = noTxt2;
                    feedbackEl.classList.add('is-empty');
                  }
                  if(resultsEl){ resultsEl.innerHTML=''; }
                  renderResultsHeader(cat, 0);
                } else {
                  if(feedbackEl){
                    var n2 = ids2.length;
                    var i18n2 = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n) || {};
                    var tmpl2 = (n2 === 1 ? i18n2.found_one : i18n2.found_many) || (n2 === 1 ? '%d attività trovata' : '%d attività trovate');
                    var msg2 = String(tmpl2).replace('%d', n2);
                    feedbackEl.textContent = msg2;
                    feedbackEl.classList.remove('is-empty');
                  }
                  renderResultsList(list2);
                  renderResultsHeader(cat, ids2.length);
                  // Auto-close active mobile modal to reveal the map (fade handled by CSS)
                  try {
                    document.querySelectorAll('.am-search-modal-overlay.is-active').forEach(function(m){
                      m.classList.remove('is-active');
                      m.setAttribute('aria-hidden','true');
                    });
                    document.documentElement.style.overflow = '';
                    document.body.style.overflow = '';
                  } catch(err){}
                }
                close();
              })
              .catch(function(){
                window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: '', cat: cat, noResults: true } }));
                if(feedbackEl){
                  var noTxt3 = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.no_results) || 'Nessun risultato';
                  feedbackEl.textContent = noTxt3;
                  feedbackEl.classList.add('is-empty');
                }
                if(resultsEl){ resultsEl.innerHTML=''; }
                renderResultsHeader(cat, 0);
                close();
              });
            return false;
          }
          // empty query and no category -> clear filter (show all)
          window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: '', cat: '' } }));
          if(feedbackEl){ feedbackEl.textContent=''; feedbackEl.classList.remove('is-empty'); }
          if(resultsEl){ resultsEl.innerHTML=''; }
          close(); // only close suggestions list
          return false;
        }
        if(resultsEl){ resultsEl.innerHTML=''; }
        if(feedbackEl){
          var searchingTxt = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.searching) || 'Ricerca…';
          feedbackEl.textContent = searchingTxt;
          feedbackEl.classList.remove('is-empty');
        }
        var url = endpoint + '?s=' + encodeURIComponent(q) + (cat? '&cat=' + encodeURIComponent(cat) : '') + '&limit=50';
        fetch(url, { credentials: 'same-origin' })
          .then(function(r){ return r.json(); })
          .then(function(json){
            var list = Array.isArray(json) ? json : [];
            var ids = list.map(function(it){ return it.id; });
            var noResults = (q.length > 0 && ids.length === 0);
            window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: ids, s: q, cat: cat, noResults: noResults } }));
            // Update feedback and results in modal
            if(noResults){
              if(feedbackEl){
                var noTxt = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.no_results) || 'Nessun risultato';
                feedbackEl.textContent = noTxt;
                feedbackEl.classList.add('is-empty');
              }
              if(resultsEl){ resultsEl.innerHTML=''; }
              renderResultsHeader(cat, 0);
            } else {
              if(feedbackEl){
                var n = ids.length;
                var i18n = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n) || {};
                var tmpl = (n === 1 ? i18n.found_one : i18n.found_many) || (n === 1 ? '%d attività trovata' : '%d attività trovate');
                var msg = String(tmpl).replace('%d', n);
                feedbackEl.textContent = msg;
                feedbackEl.classList.remove('is-empty');
              }
              renderResultsList(list);
              renderResultsHeader(cat, ids.length);
              // Auto-close active mobile modal to reveal the map (fade handled by CSS)
              try {
                document.querySelectorAll('.am-search-modal-overlay.is-active').forEach(function(m){
                  m.classList.remove('is-active');
                  m.setAttribute('aria-hidden','true');
                });
                document.documentElement.style.overflow = '';
                document.body.style.overflow = '';
              } catch(err){}
            }
            close(); // only close suggestions list
          })
          .catch(function(){
            // On error, treat as no results for a non-empty query
            var noResults = (q.length > 0);
            window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: q, cat: cat, noResults: noResults } }));
            if(feedbackEl){
              var noTxt = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.no_results) || 'Nessun risultato';
              feedbackEl.textContent = noTxt;
              feedbackEl.classList.add('is-empty');
            }
            if(resultsEl){ resultsEl.innerHTML=''; }
            close(); // only close suggestions list
          });
        return false;
      });
    }

    // Close suggestions on outside click (but not when clicking inside panel)
    document.addEventListener('click', function(e){
      if(panel && panel.contains(e.target)) return;
      if(!cont.contains(e.target) && e.target !== input){ close(); }
    });
    input.addEventListener('blur', function(){ setTimeout(close, 150); });

    if(catSelect){ catSelect.addEventListener('change', function(){
      // When category changes in desktop sidebar, filter map and list accordingly
      var q = (input.value || '').trim();
      var cat = catSelect && catSelect.value ? catSelect.value : '';
      // Clear previous feedback/results
      if(feedbackEl){ feedbackEl.textContent=''; feedbackEl.classList.remove('is-empty'); }
      if(resultsEl){ resultsEl.innerHTML=''; }

      // If neither query nor category is provided, clear filter (show all)
      if(!q && !cat){
        window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: '', cat: '' } }));
        return;
      }

      // Show searching feedback
      if(feedbackEl){
        var searchingTxt = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.searching) || 'Ricerca…';
        feedbackEl.textContent = searchingTxt;
        feedbackEl.classList.remove('is-empty');
      }

      // Build request URL (allow category-only queries)
      var url = endpoint + '?limit=50' + (q ? ('&s=' + encodeURIComponent(q)) : '') + (cat ? ('&cat=' + encodeURIComponent(cat)) : '');
      fetch(url, { credentials: 'same-origin' })
        .then(function(r){ return r.json(); })
        .then(function(json){
          var list = Array.isArray(json) ? json : [];
          var ids = list.map(function(it){ return it.id; });
          var noResults = ((q || cat) && ids.length === 0);
          // Update map markers
          window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: ids, s: q, cat: cat, noResults: noResults } }));

          // Update feedback and results list in the sidebar/modal
          if(noResults){
            if(feedbackEl){
              var noTxt = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.no_results) || 'Nessun risultato';
              feedbackEl.textContent = noTxt;
              feedbackEl.classList.add('is-empty');
            }
            if(resultsEl){ resultsEl.innerHTML=''; }
            renderResultsHeader(cat, 0);
          } else {
            if(feedbackEl){
              var n = ids.length;
              var i18n = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n) || {};
              var tmpl = (n === 1 ? i18n.found_one : i18n.found_many) || (n === 1 ? '%d attività trovata' : '%d attività trovate');
              var msg = String(tmpl).replace('%d', n);
              feedbackEl.textContent = msg;
              feedbackEl.classList.remove('is-empty');
            }
            renderResultsList(list);
            renderResultsHeader(cat, ids.length);
          }

          // Also update suggestions if user has typed enough characters
          if(q && q.length >= 2){ renderSuggestions(cont, list); setActive(-1); }
        })
        .catch(function(){
          // On error, show no results if we had a filter
          var hadFilter = (!!q || !!cat);
          window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: q, cat: cat, noResults: hadFilter } }));
          if(feedbackEl){
            var noTxt = (window.AM_SEARCH_DATA && AM_SEARCH_DATA.i18n && AM_SEARCH_DATA.i18n.no_results) || 'Nessun risultato';
            feedbackEl.textContent = noTxt;
            feedbackEl.classList.add('is-empty');
          }
          if(resultsEl){ resultsEl.innerHTML=''; }
          renderResultsHeader(cat, 0);
        });
    }); }
  }

  function boot(){
    if(!window.AM_SEARCHES || !AM_SEARCHES.length) return;
    AM_SEARCHES.forEach(function(cfg){
      var input = document.getElementById(cfg.inputId);
      if(!input) return;
      var cat = cfg.catSelectId ? document.getElementById(cfg.catSelectId) : null;
      attach(input, cat);

      // Modal open/close handling and stacking fix (move modal to <body>)
      if(!cfg.modalId){ return; }
      var modal = document.getElementById(cfg.modalId);
      if(!modal){ return; }
      var openBtn = document.querySelector('button.am-search-open-modal[aria-controls="'+cfg.modalId+'"]');
      if(!openBtn){ return; }

      function mountToBody(){
        if(modal.parentNode !== document.body){
          document.body.appendChild(modal);
        }
      }

      function openModal(){
        mountToBody();
        modal.classList.add('is-active');
        modal.setAttribute('aria-hidden', 'false');
        // prevent background scroll
        document.documentElement.style.overflow = 'hidden';
        document.body.style.overflow = 'hidden';
        // focus input
        setTimeout(function(){ try{ input.focus(); }catch(e){} }, 50);
      }
      function closeModal(){
        modal.classList.remove('is-active');
        modal.setAttribute('aria-hidden', 'true');
        document.documentElement.style.overflow = '';
        document.body.style.overflow = '';
      }

      openBtn.addEventListener('click', function(e){ e.preventDefault(); openModal(); });

      // Close button
      var closeBtn = modal.querySelector('.am-search-close-modal');
      if(closeBtn){ closeBtn.addEventListener('click', function(e){ e.preventDefault(); closeModal(); }); }

      // Click outside content closes
      modal.addEventListener('mousedown', function(e){
        var content = modal.querySelector('.am-search-modal-content');
        if(content && !content.contains(e.target)){
          closeModal();
        }
      });

      // Escape to close
      document.addEventListener('keydown', function(ev){ if(ev.key === 'Escape' && modal.classList.contains('is-active')){ closeModal(); } });
    });
  }

  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', boot);
  } else { boot(); }

  // Delegated fallback: ensure reset works even if per-form binding failed
  document.addEventListener('click', function(e){
    var btn = e.target.closest && e.target.closest('.am-search-reset');
    if(!btn) return;
    e.preventDefault();
    try {
      var form = btn.closest('form');
      if(!form) return;
      var input = form.querySelector('.am-search-input');
      var cat = form.querySelector('.am-search-cat');
      var feedbackEl = form.parentNode ? form.parentNode.querySelector('.am-search-feedback') : null;
      var resultsEl = form.parentNode ? form.parentNode.querySelector('.am-search-results') : null;
      if(input){ input.value=''; }
      if(cat){
        cat.value='';
        try { cat.dispatchEvent(new Event('change', { bubbles:true })); } catch(_){
          var evt = document.createEvent && document.createEvent('HTMLEvents');
          if(evt){ evt.initEvent('change', true, false); cat.dispatchEvent(evt); }
        }
      }
      if(feedbackEl){ feedbackEl.textContent=''; feedbackEl.classList.remove('is-empty'); }
      if(resultsEl){ resultsEl.innerHTML=''; }
      // Close any suggestions container near the input
      var sugg = form.querySelector('.am-search-suggestions');
      if(sugg){ sugg.style.display='none'; sugg.innerHTML=''; }
      // Show all markers again
      window.dispatchEvent(new CustomEvent('AM_FILTER_MARKERS', { detail: { ids: [], s: '', cat: '' } }));
    } catch(_){}
  });
})();
