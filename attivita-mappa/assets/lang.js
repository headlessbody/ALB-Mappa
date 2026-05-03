(function(){
  // Simple cookie helpers
  function setCookie(name, value, days){
    try{
      var d = new Date();
      d.setTime(d.getTime() + (days*24*60*60*1000));
      var expires = 'expires=' + d.toUTCString();
      document.cookie = name + '=' + encodeURIComponent(value) + ';' + expires + ';path=/;SameSite=Lax';
    }catch(e){}
  }
  function getCookie(name){
    try{
      var nameEQ = name + '=';
      var ca = document.cookie.split(';');
      for(var i=0;i<ca.length;i++){
        var c = ca[i];
        while(c.charAt(0)==' ') c = c.substring(1,c.length);
        if(c.indexOf(nameEQ) === 0) return decodeURIComponent(c.substring(nameEQ.length,c.length));
      }
    }catch(e){}
    return '';
  }

  function normCode(code){
    if(!code) return '';
    // Normalize: it, it-it, it_IT, EN, en_US
    code = String(code).trim();
    if(!code) return '';
    // Replace hyphen with underscore for consistency
    code = code.replace('-', '_');
    // Lowercase language, uppercase region if present
    var parts = code.split('_');
    if(parts.length === 1){ return parts[0].toLowerCase(); }
    return parts[0].toLowerCase() + '_' + parts[1].toUpperCase();
  }

  function currentLangCode(){
    try{
      // Try TranslatePress selected language item
      var sel = document.querySelector('.trp-language-switcher .trp-ls-selected-language a, .trp-language-switcher .trp-ls-selected-language');
      if(sel){
        var c = sel.getAttribute('data-trp-iso-code') || sel.getAttribute('hreflang');
        if(c) return normCode(c);
      }
      // Fallback to <html lang="it-IT">
      var htmlLang = document.documentElement.getAttribute('lang') || '';
      if(htmlLang) return normCode(htmlLang);
    }catch(e){}
    return '';
  }

  function extractLangFromHref(href){
    try{
      if(!href) return '';
      // Parameter ?trp_language=xx or xx_XX
      var u = new URL(href, window.location.href);
      var p = u.searchParams.get('trp_language');
      if(p) return normCode(p);
      // Try to infer from hreflang-like path segment (e.g., /en/ or /it/)
      // If TranslatePress uses subdirectory, first path segment is the lang code when not default.
      var path = u.pathname.replace(/^\/+/, '');
      var seg = path.split('/')[0] || '';
      if(seg){
        // accept 2-letter or 2+2 pattern with hyphen/underscore
        if(/^[a-zA-Z]{2}([_-][a-zA-Z]{2})?$/.test(seg)){
          return normCode(seg);
        }
      }
    }catch(e){}
    return '';
  }

  function findSwitcherLinkFor(code){
    if(!code) return null;
    code = normCode(code);
    // Try multiple common selectors used by TranslatePress switchers
    var links = document.querySelectorAll('.trp-language-switcher a, a[data-trp-iso-code], a[hreflang]');
    for(var i=0;i<links.length;i++){
      var a = links[i];
      var c = a.getAttribute('data-trp-iso-code') || a.getAttribute('hreflang') || extractLangFromHref(a.getAttribute('href'));
      if(normCode(c) === code){ return a; }
    }
    return null;
  }

  // Persist on click
  document.addEventListener('click', function(ev){
    var a = ev.target.closest('a');
    if(!a) return;
    // Only handle TranslatePress language links
    var isTrpLink = a.closest('.trp-language-switcher') || a.hasAttribute('data-trp-iso-code') || /[?&]trp_language=/.test(a.search||'') || /[?&]trp_language=/.test((a.getAttribute('href')||''));
    if(!isTrpLink) return;
    var code = a.getAttribute('data-trp-iso-code') || a.getAttribute('hreflang') || extractLangFromHref(a.getAttribute('href'));
    code = normCode(code);
    if(code){
      // Save both our cookie and TranslatePress cookie name for compatibility
      setCookie('am_lang', code, 365);
      setCookie('trp_language', code, 365);
      try{ sessionStorage.setItem('am_lang_redirected', '0'); }catch(e){}
    }
  }, true);

  // On load: if we have a saved language different from current, go to that version of current page
  function maybeRedirectToSavedLanguage(){
    try{
      if(sessionStorage.getItem('am_lang_redirected') === '1') return; // prevent loops in same session
    }catch(e){}
    var saved = normCode(getCookie('am_lang') || getCookie('trp_language'));
    var cur = currentLangCode();

    // If no cookie yet but we can detect the current language, persist it now for next visits
    if(!saved && cur){
      setCookie('am_lang', cur, 365);
      setCookie('trp_language', cur, 365);
      saved = cur;
    }

    if(!saved) return;
    if(saved && cur && saved === cur) return; // already on desired language

    // Find a switcher link that points to this same page in the saved language, if available
    var link = findSwitcherLinkFor(saved);
    if(link && link.href){
      try{ sessionStorage.setItem('am_lang_redirected', '1'); }catch(e){}
      window.location.href = link.href;
      return;
    }
    // Fallback: if no switcher or link found, try appending/updating ?trp_language
    try{
      var url = new URL(window.location.href);
      url.searchParams.set('trp_language', saved);
      sessionStorage.setItem('am_lang_redirected', '1');
      window.location.href = url.toString();
    }catch(e){}
  }

  if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', maybeRedirectToSavedLanguage);
  } else {
    maybeRedirectToSavedLanguage();
  }
})();