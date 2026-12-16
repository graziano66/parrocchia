/*
 * Gestione Parrocchia - comportamento delle pagine (nessuna dipendenza).
 *
 * Ordinamento e ricerca nelle tabelle, dialoghi di modifica e di conferma,
 * messaggi, tema chiaro/scuro, menu compresso, dialogo del movimento.
 */
(function () {
  'use strict';

  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };

  function leggiJson(id) {
    var el = document.getElementById(id);
    if (!el) return null;
    try { return JSON.parse(el.textContent); } catch (e) { return null; }
  }

  function memoria(chiave, valore) {
    try {
      if (valore === undefined) return localStorage.getItem(chiave);
      localStorage.setItem(chiave, valore);
    } catch (e) { /* storage non disponibile */ }
    return null;
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  /** 1234.5 -> "1.234,50" */
  function fmtImporto(v) {
    var n = Math.round((Number(v) || 0) * 100) / 100;
    if (Math.abs(n) < 0.005) n = 0;
    var neg = n < 0;
    var p = Math.abs(n).toFixed(2).split('.');
    p[0] = p[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (neg ? '-' : '') + p[0] + ',' + p[1];
  }

  function normalizzaImporto(s) {
    var t = String(s || '').trim().replace(/[\s €]/g, '');
    if (t.indexOf(',') >= 0) t = t.replace(/\./g, '').replace(',', '.');
    return t;
  }

  function importoValido(s) {
    var t = normalizzaImporto(s);
    return t !== '' && !isNaN(Number(t)) && isFinite(Number(t));
  }

  // -------------------------------------------------------------------------
  // Messaggi (SnackBar) e conferme
  // -------------------------------------------------------------------------

  var timerAvviso = null;
  function avviso(testo, errore) {
    var s = $('#snackbar');
    if (!s) { window.alert(testo); return; }
    s.textContent = testo;
    s.classList.toggle('errore', !!errore);
    s.classList.add('active');
    clearTimeout(timerAvviso);
    timerAvviso = setTimeout(function () { s.classList.remove('active'); }, errore ? 6000 : 4000);
  }

  function conferma(messaggio, opz) {
    opz = opz || {};
    var d = $('#dlg-conferma');
    if (!d) return Promise.resolve(window.confirm(messaggio));
    return new Promise(function (risolvi) {
      var si = $('[data-si]', d);
      var no = $('[data-no]', d);
      $('[data-titolo]', d).textContent = opz.titolo || 'Conferma';
      $('[data-messaggio]', d).textContent = messaggio;
      si.textContent = opz.ok || 'Conferma';
      si.classList.toggle('distruttivo', !!opz.distruttivo);
      var fatto = false;
      function fine(v) {
        if (fatto) return;
        fatto = true;
        si.onclick = no.onclick = null;
        d.removeEventListener('close', suChiusura);
        if (d.open) d.close();
        risolvi(v);
      }
      function suChiusura() { fine(false); }
      si.onclick = function () { fine(true); };
      no.onclick = function () { fine(false); };
      d.addEventListener('close', suChiusura);
      d.showModal();
      si.focus();
    });
  }

  // -------------------------------------------------------------------------
  // Tema e menu
  // -------------------------------------------------------------------------

  function aggiornaVoceTema() {
    var scuro = document.body.classList.contains('dark');
    $$('[data-icona-tema]').forEach(function (i) { i.textContent = scuro ? 'light_mode' : 'dark_mode'; });
    $$('[data-testo-tema]').forEach(function (s) { s.textContent = scuro ? 'Tema chiaro' : 'Tema scuro'; });
  }

  function aggiornaComprimi() {
    var c = document.body.classList.contains('compatto');
    $$('[data-comprimi]').forEach(function (b) { b.title = c ? 'Espandi menu' : 'Comprimi menu'; });
  }

  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-tema]');
    if (t) {
      e.preventDefault();
      var scuro = !document.body.classList.contains('dark');
      document.body.classList.toggle('dark', scuro);
      document.body.classList.toggle('light', !scuro);
      memoria('p3_tema', scuro ? 'dark' : 'light');
      aggiornaVoceTema();
      return;
    }
    var c = e.target.closest('[data-comprimi]');
    if (c) {
      var compatto = !document.body.classList.contains('compatto');
      document.body.classList.toggle('compatto', compatto);
      memoria('p3_menu', compatto ? 'compatto' : 'esteso');
      aggiornaComprimi();
      return;
    }
    var a = e.target.closest('[data-avviso]');
    if (a) {
      e.preventDefault();
      e.stopPropagation();
      avviso(a.getAttribute('data-avviso'), true);
    }
  }, true);

  // -------------------------------------------------------------------------
  // Parametri della pagina (ordinamento e ricerca seguono stampa e CSV)
  // -------------------------------------------------------------------------

  function aggiornaParametri(valori) {
    try {
      var u = new URL(window.location.href);
      Object.keys(valori).forEach(function (k) {
        if (valori[k] === null || valori[k] === '') u.searchParams.delete(k);
        else u.searchParams.set(k, valori[k]);
      });
      window.history.replaceState(null, '', u.toString());
    } catch (e) { /* niente */ }
    $$('a.segue-tabella').forEach(function (a) {
      var u = new URL(a.href, window.location.href);
      Object.keys(valori).forEach(function (k) {
        if (valori[k] === null || valori[k] === '') u.searchParams.delete(k);
        else u.searchParams.set(k, valori[k]);
      });
      a.href = u.toString();
    });
    if ('q' in valori) $$('[data-campo-q]').forEach(function (i) { i.value = valori.q || ''; });
    if ('ord' in valori) $$('[data-campo-ord]').forEach(function (i) { i.value = valori.ord; });
    if ('dir' in valori) $$('[data-campo-dir]').forEach(function (i) { i.value = valori.dir; });
  }

  // -------------------------------------------------------------------------
  // Tabelle: ordinamento, ricerca, doppio clic
  // -------------------------------------------------------------------------

  function righeDati(t) {
    return Array.prototype.filter.call(t.tBodies[0].rows, function (r) {
      return !r.classList.contains('riga-vuota');
    });
  }

  function chiaveCella(cella, numerica) {
    if (!cella) return numerica ? 0 : '';
    var v = cella.hasAttribute('data-k') ? cella.getAttribute('data-k') : cella.textContent;
    return numerica ? (parseFloat(v) || 0) : v.toLowerCase();
  }

  function ordina(t, th, dir) {
    var indice = th.cellIndex;
    var numerica = th.getAttribute('data-tipo') === 'num';
    var corpo = t.tBodies[0];
    var dati = righeDati(t).map(function (r) {
      return { r: r, n: Number(r.getAttribute('data-n')), k: chiaveCella(r.cells[indice], numerica) };
    });
    var segno = dir === 'desc' ? -1 : 1;
    dati.sort(function (a, b) {
      if (a.k < b.k) return -segno;
      if (a.k > b.k) return segno;
      return a.n - b.n;
    });
    var vuota = corpo.querySelector('tr.riga-vuota');
    dati.forEach(function (d) { corpo.insertBefore(d.r, vuota); });
    $$('th.ord', t).forEach(function (x) { x.classList.remove('attivo', 'asc', 'desc'); });
    th.classList.add('attivo', dir);
    aggiornaParametri({ ord: th.getAttribute('data-col'), dir: dir });
  }

  function filtra(t, testo) {
    var q = testo.trim().toLowerCase();
    var righe = righeDati(t);
    var n = 0;
    var tot = 0;
    righe.forEach(function (r) {
      var vis = !q || (r.getAttribute('data-cerca') || '').indexOf(q) >= 0;
      r.hidden = !vis;
      if (vis) {
        n++;
        tot += parseFloat(r.getAttribute('data-importo') || '0') || 0;
      }
    });
    var vuota = t.querySelector('tr.riga-vuota');
    if (vuota && righe.length) vuota.hidden = n > 0;
    var c = $('#conteggio');
    if (c && c.hasAttribute('data-formato')) {
      c.textContent = c.getAttribute('data-formato').replace('{n}', n).replace('{tot}', fmtImporto(tot));
    }
  }

  function initTabelle() {
    $$('table.dati').forEach(function (t) {
      if (!t.tBodies[0]) return;
      righeDati(t).forEach(function (r, i) {
        if (!r.hasAttribute('data-n')) r.setAttribute('data-n', i);
      });
      if (t.hasAttribute('data-ordinabile') && t.tHead) {
        t.tHead.addEventListener('click', function (e) {
          var th = e.target.closest('th.ord');
          if (!th) return;
          var dir = 'asc';
          if (th.classList.contains('attivo')) dir = th.classList.contains('asc') ? 'desc' : 'asc';
          ordina(t, th, dir);
        });
      }
      t.addEventListener('dblclick', function (e) {
        var r = e.target.closest('tr[data-doppio-clic]');
        if (!r || e.target.closest('button, a, form')) return;
        var tipo = r.getAttribute('data-doppio-clic');
        if (tipo === 'modifica' && document.body.classList.contains('sola-lettura')) return;
        var b = tipo === 'mastrino' ? $('[data-mastrino]', r) : $('[data-modo="modifica"]', r);
        if (b) b.click();
      });
    });

    $$('input[data-cerca-in]').forEach(function (inp) {
      var t = document.getElementById(inp.getAttribute('data-cerca-in'));
      if (!t) return;
      var timer = null;
      inp.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
          filtra(t, inp.value);
          aggiornaParametri({ q: inp.value.trim() });
        }, 200);
      });
      if (inp.value) filtra(t, inp.value);
    });
  }

  // -------------------------------------------------------------------------
  // Invio automatico dei filtri
  // -------------------------------------------------------------------------

  function invia(form) {
    if (!form) return;
    if (form.requestSubmit) form.requestSubmit(); else form.submit();
  }

  function initInvioAutomatico() {
    document.addEventListener('change', function (e) {
      var el = e.target;
      if (!el.matches || !el.matches('[data-invia-subito]')) return;
      if (el.type === 'date') {
        // Mentre si scrive l'anno a mano il campo passa per date come
        // 0002-01-01: si aspetta che l'anno sia completo.
        clearTimeout(el._timer);
        var anno = parseInt((el.value || '').slice(0, 4), 10);
        if (el.value && !(anno >= 1900)) return;
        el._timer = setTimeout(function () { invia(el.form); }, 500);
        return;
      }
      invia(el.form);
    });
    document.addEventListener('input', function (e) {
      var el = e.target;
      if (!el.matches || !el.matches('[data-invia-ritardo]')) return;
      clearTimeout(el._timer);
      el._timer = setTimeout(function () {
        if (el.value.trim() === '' || importoValido(el.value)) invia(el.form);
      }, 450);
    });
  }

  // -------------------------------------------------------------------------
  // Dialoghi
  // -------------------------------------------------------------------------

  function riempi(form, dati) {
    Object.keys(dati).forEach(function (k) {
      if (k.charAt(0) === '_') return;
      var el = form.elements.namedItem(k);
      if (!el || el.length !== undefined && !el.tagName) return;
      if (el.type === 'checkbox') el.checked = Number(dati[k]) === 1 || dati[k] === true;
      else el.value = dati[k] === null || dati[k] === undefined ? '' : dati[k];
    });
  }

  function pulisciErrori(form) {
    $$('.field.invalid', form).forEach(function (f) { f.classList.remove('invalid'); });
    $$('.field > .errore-campo', form).forEach(function (s) { s.remove(); });
    var box = $('[data-errore]', form);
    if (box) { box.hidden = true; box.textContent = ''; }
  }

  function segnaErrore(campo, messaggio) {
    var f = campo.closest('.field');
    if (!f) return;
    f.classList.add('invalid');
    var s = document.createElement('span');
    s.className = 'errore-campo';
    s.textContent = messaggio;
    f.appendChild(s);
  }

  /** Controlli generici: required, data-min (lunghezza minima), pattern. */
  function valida(form) {
    pulisciErrori(form);
    var primo = null;
    $$('input, select, textarea', form).forEach(function (el) {
      if (el.type === 'hidden' || el.disabled) return;
      var v = el.value.trim();
      var msg = null;
      if (el.required && v === '') msg = el.getAttribute('data-messaggio') || 'Campo obbligatorio';
      else if (v !== '' && el.getAttribute('data-min') && v.length < Number(el.getAttribute('data-min'))) {
        msg = 'Almeno ' + el.getAttribute('data-min') + ' caratteri';
      } else if (v !== '' && el.pattern && !new RegExp('^(?:' + el.pattern + ')$').test(v)) {
        msg = el.getAttribute('data-messaggio') || 'Valore non valido';
      }
      if (msg) {
        segnaErrore(el, msg);
        if (!primo) primo = el;
      }
    });
    if (primo) primo.focus();
    return !primo;
  }

  var iniziali = new WeakMap();

  function apriDialogo(dlg, modo, dati) {
    var form = $('form', dlg);
    if (form) {
      if (!iniziali.has(form)) {
        var nascosti = {};
        $$('input[type=hidden]', form).forEach(function (i) { if (i.name) nascosti[i.name] = i.value; });
        iniziali.set(form, nascosti);
      }
      form.reset();
      var h = iniziali.get(form);
      Object.keys(h).forEach(function (k) {
        var el = form.elements.namedItem(k);
        if (el && el.type === 'hidden') el.value = h[k];
      });
      pulisciErrori(form);
      if (dati) riempi(form, dati);
    }
    var titolo = $('[data-titolo]', dlg);
    if (titolo && dlg.hasAttribute('data-titolo-nuovo')) {
      titolo.textContent = (dati && dati._titolo) || dlg.getAttribute('data-titolo-nuovo');
    }
    dlg.setAttribute('data-modo', modo || 'nuovo');
    dlg.dispatchEvent(new CustomEvent('apertura', { detail: { modo: modo || 'nuovo', dati: dati || null } }));
    if (!dlg.open) dlg.showModal();
    var primo = $('[data-autofocus]', dlg)
      || $('input:not([type=hidden]):not([disabled]):not([type=radio]), select, textarea', dlg);
    if (primo) {
      primo.focus();
      if (primo.select && primo.type !== 'date') primo.select();
    }
  }

  function chiudiDialogo(dlg) {
    if (dlg.hasAttribute('data-movimento')) {
      dlg.dispatchEvent(new CustomEvent('richiesta-chiusura'));
      return;
    }
    dlg.close();
  }

  function initDialoghi() {
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-apri]');
      if (b) {
        var dlg = document.getElementById(b.getAttribute('data-apri'));
        if (!dlg) return;
        var riga = b.closest('tr[data-riga]');
        var dati = null;
        if (riga) {
          try { dati = JSON.parse(riga.getAttribute('data-riga')); } catch (err) { dati = null; }
        }
        apriDialogo(dlg, b.getAttribute('data-modo') || 'nuovo', dati);
        return;
      }
      var c = e.target.closest('[data-chiudi]');
      if (c) {
        var d = c.closest('dialog');
        if (d) d.close();
      }
    });

    $$('dialog.dlg').forEach(function (dlg) {
      // Clic fuori dal dialogo = Annulla.
      dlg.addEventListener('mousedown', function (e) {
        if (e.target !== dlg) return;
        var r = dlg.getBoundingClientRect();
        var fuori = e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        if (fuori) chiudiDialogo(dlg);
      });
      var form = $('form[data-valida]', dlg);
      if (form) {
        form.addEventListener('submit', function (e) {
          if (!valida(form)) e.preventDefault();
        });
      }
    });

    $$('dialog[data-apri-subito]').forEach(function (dlg) { apriDialogo(dlg, 'nuovo', null); });

    // Moduli con conferma (Elimina, Togli): dialogo Material al posto di confirm().
    document.addEventListener('submit', function (e) {
      var f = e.target;
      if (!f.hasAttribute('data-conferma') || f._confermato) return;
      e.preventDefault();
      conferma(f.getAttribute('data-conferma'), {
        ok: f.getAttribute('data-conferma-ok') || 'Conferma',
        distruttivo: true
      }).then(function (ok) {
        if (!ok) return;
        f._confermato = true;
        f.submit();
      });
    });

    // Attesa sul login (il server rallenta di proposito i tentativi errati).
    $$('form[data-attesa]').forEach(function (f) {
      f.addEventListener('submit', function () { f.classList.add('attesa'); });
    });

    // Dialogo utente: password obbligatoria solo per un nuovo utente.
    var dlgUtente = $('#dlg-utente');
    if (dlgUtente) {
      dlgUtente.addEventListener('apertura', function (e) {
        var pw = $('[data-password-utente]', dlgUtente);
        var lab = pw.parentNode.querySelector('label');
        var nuovo = e.detail.modo !== 'modifica';
        pw.required = nuovo;
        pw.setAttribute('data-min', '8');
        pw.setAttribute('data-messaggio', "La password e' obbligatoria");
        lab.textContent = lab.getAttribute(nuovo ? 'data-etichetta-nuovo' : 'data-etichetta-modifica');
      });
    }

    // Nuovo esercizio: spiega da quale esercizio verranno copiate le anagrafiche.
    $$('input[data-anni]').forEach(function (inp) {
      var anni = [];
      try { anni = JSON.parse(inp.getAttribute('data-anni')) || []; } catch (err) { anni = []; }
      var info = inp.closest('form').querySelector('[data-info-esercizio]');
      function aggiorna() {
        var a = parseInt(inp.value, 10) || 0;
        var prec = anni.filter(function (x) { return x < a; });
        info.textContent = prec.length
          ? "Piano dei conti, capitoli e conti di saldo verranno copiati dall'esercizio "
            + Math.max.apply(null, prec) + ', con i movimenti di riporto al 1 gennaio.'
          : 'Verranno create tabelle vuote.';
      }
      inp.addEventListener('input', aggiorna);
      var dlgAnno = inp.closest('dialog');
      if (dlgAnno) dlgAnno.addEventListener('apertura', aggiorna);
      aggiorna();
    });

    // Filtro testuale di un elenco di scelta (Aggiungi conto).
    $$('input[data-filtra-lista]').forEach(function (inp) {
      var lista = document.getElementById(inp.getAttribute('data-filtra-lista'));
      inp.addEventListener('input', function () {
        var q = inp.value.trim().toLowerCase();
        $$('[data-cerca]', lista).forEach(function (v) {
          v.hidden = q !== '' && v.getAttribute('data-cerca').indexOf(q) < 0;
        });
      });
    });

    // Estratto conto (Saldi): caricato dal server nel dialogo.
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-mastrino]');
      if (!b) return;
      var dlg = $('#dlg-mastrino');
      var cont = $('[data-contenuto]', dlg);
      $('[data-titolo]', dlg).textContent = b.getAttribute('data-titolo') || 'Estratto conto';
      cont.innerHTML = '<div class="vuoto-centro"><progress class="circle"></progress></div>';
      if (!dlg.open) dlg.showModal();
      fetch(b.getAttribute('data-mastrino'), { credentials: 'same-origin' })
        .then(function (r) {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.text();
        })
        .then(function (html) { cont.innerHTML = html; })
        .catch(function () {
          cont.innerHTML = '<div class="box-errore"><i>error</i><span>Impossibile caricare l\'estratto conto.</span></div>';
        });
    });
  }

  // -------------------------------------------------------------------------
  // Campo conto con ricerca (DropdownMenu della versione Flutter)
  // -------------------------------------------------------------------------

  var TIPI = { '10': 'Raggruppamento', '1': 'Entrata', '-1': 'Uscita', '0': 'Patrimoniale' };

  function Combo(el, conti) {
    var testo = $('[data-combo-testo]', el);
    var valore = $('[data-combo-valore]', el);
    var menu = $('.combo-menu', el);
    var ammesso = null;
    var voci = [];
    var evid = -1;
    var self = this;

    function etichetta(c) { return c.c + '  ' + c.d; }
    function trova(codice) {
      for (var i = 0; i < conti.length; i++) if (conti[i].c === codice) return conti[i];
      return null;
    }
    function elenco() {
      var att = valore.value;
      return conti.filter(function (c) { return !ammesso || ammesso(c) || c.c === att; });
    }
    function mostraTesto() {
      var c = trova(valore.value);
      testo.value = c ? etichetta(c) : valore.value;
    }
    function aperto() { return !menu.hidden; }
    function chiudi() { menu.hidden = true; evid = -1; }
    function posiziona() {
      var r = testo.closest('.field').getBoundingClientRect();
      var sotto = window.innerHeight - r.bottom - 8;
      var sopra = r.top - 8;
      menu.style.left = r.left + 'px';
      menu.style.width = r.width + 'px';
      if (sotto >= 220 || sotto >= sopra) {
        menu.style.top = (r.bottom + 2) + 'px';
        menu.style.bottom = 'auto';
        menu.style.maxHeight = Math.min(360, sotto) + 'px';
      } else {
        menu.style.top = 'auto';
        menu.style.bottom = (window.innerHeight - r.top + 2) + 'px';
        menu.style.maxHeight = Math.min(360, sopra) + 'px';
      }
    }
    function disegna(q) {
      q = (q || '').trim().toLowerCase();
      voci = elenco().filter(function (c) { return !q || etichetta(c).toLowerCase().indexOf(q) >= 0; });
      menu.innerHTML = voci.length
        ? voci.map(function (c, i) {
          return '<div class="combo-voce" data-i="' + i + '"><div class="combo-titolo">' + esc(c.d)
            + '</div><div class="combo-sotto">' + esc(c.c) + ' - ' + esc(TIPI[String(c.t)] || c.t) + '</div></div>';
        }).join('')
        : '<div class="combo-vuoto">Nessun conto trovato</div>';
      evid = -1;
    }
    function apri(q) {
      disegna(q);
      menu.hidden = false;
      posiziona();
      var att = voci.map(function (c) { return c.c; }).indexOf(valore.value);
      if (att >= 0 && !q) evidenzia(att);
    }
    function evidenzia(i) {
      var el2 = menu.querySelectorAll('.combo-voce');
      if (!el2.length) return;
      evid = (i + el2.length) % el2.length;
      Array.prototype.forEach.call(el2, function (v, k) { v.classList.toggle('evidenziata', k === evid); });
      el2[evid].scrollIntoView({ block: 'nearest' });
    }
    function scegli(c) {
      valore.value = c.c;
      testo.value = etichetta(c);
      chiudi();
      el.dispatchEvent(new CustomEvent('cambio', { bubbles: true }));
    }
    /** Testo scritto ma nessuna voce scelta: una sola corrispondenza vale come scelta. */
    function confermaTesto() {
      var c = trova(valore.value);
      if (c && testo.value === etichetta(c)) return;
      var q = testo.value.trim().toLowerCase();
      if (q === '') {
        valore.value = '';
        el.dispatchEvent(new CustomEvent('cambio', { bubbles: true }));
        return;
      }
      var esatto = trova(testo.value.trim());
      var cand = esatto ? [esatto] : elenco().filter(function (x) { return etichetta(x).toLowerCase().indexOf(q) >= 0; });
      if (cand.length === 1) scegli(cand[0]); else mostraTesto();
    }

    testo.addEventListener('focus', function () { testo.select(); apri(''); });
    testo.addEventListener('click', function () { if (!aperto()) apri(''); });
    testo.addEventListener('input', function () { apri(testo.value); });
    testo.addEventListener('blur', function () {
      setTimeout(function () { chiudi(); confermaTesto(); }, 120);
    });
    testo.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown') { e.preventDefault(); if (!aperto()) apri(''); evidenzia(evid + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); if (!aperto()) apri(''); evidenzia(evid - 1); }
      else if (e.key === 'Enter') {
        if (aperto() && (evid >= 0 || voci.length === 1)) {
          e.preventDefault();
          scegli(voci[evid >= 0 ? evid : 0]);
        } else if (aperto()) {
          e.preventDefault();
        }
      } else if (e.key === 'Escape' && aperto()) {
        e.preventDefault();
        e.stopPropagation();
        chiudi();
        mostraTesto();
      }
    });
    menu.addEventListener('mousedown', function (e) {
      e.preventDefault();
      var v = e.target.closest('.combo-voce');
      if (v) scegli(voci[Number(v.getAttribute('data-i'))]);
    });
    window.addEventListener('resize', function () { if (aperto()) posiziona(); });
    // Se il dialogo scorre, il menu (fisso sulla finestra) resterebbe indietro.
    var contenitore = el.closest('dialog');
    if (contenitore) contenitore.addEventListener('scroll', function () { if (aperto()) chiudi(); });

    self.chiudi = chiudi;
    /** Imposta valore e filtro del lato (null = tutti i conti). */
    self.imposta = function (codice, filtro) {
      ammesso = filtro;
      valore.value = codice || '';
      mostraTesto();
    };
    self.valore = function () { return valore.value; };
    self.campo = testo;
    self.esiste = function (codice, filtro) {
      var c = trova(codice);
      return !!c && (!filtro || filtro(c));
    };
  }

  // Convenzione: un'entrata ha il conto di entrata in AVERE, un'uscita il
  // conto di uscita in DARE; i patrimoniali vanno su entrambi i lati.
  function ammessoDare(c) { return c.t === 0 || c.t === -1; }
  function ammessoAvere(c) { return c.t === 0 || c.t === 1; }

  // -------------------------------------------------------------------------
  // Dialogo movimento (Prima nota)
  // -------------------------------------------------------------------------

  /** Centro di costo proposto per un nuovo movimento (ID del capitolo). */
  var CAPITOLO_PREDEFINITO = 2;

  function initMovimento() {
    var dlg = $('#dlg-mov');
    if (!dlg) return;
    var form = $('form', dlg);
    var conti = leggiJson('dati-conti') || [];
    var ultimo = leggiJson('dati-ultimo');
    var capitoli = leggiJson('dati-capitoli') || [];
    var dare = new Combo($('[data-combo="dare"]', dlg), conti);
    var avere = new Combo($('[data-combo="avere"]', dlg), conti);

    var inserimento = true;
    var iniziale = '';

    function campo(n) { return form.elements.namedItem(n); }
    function istantanea() {
      return JSON.stringify(['importo', 'descrizione', 'data', 'idCapitolo', 'dare', 'avere'].map(function (n) {
        return campo(n).value;
      }));
    }
    // Data proposta dal server: oggi se cade nell'esercizio aperto,
    // altrimenti il 31/12 (o il 1/1) di quell'esercizio.
    function dataProposta() {
      return campo('data').defaultValue;
    }

    dlg.addEventListener('apertura', function (e) {
      var modo = e.detail.modo;
      var dati = e.detail.dati || {};
      inserimento = modo !== 'modifica';
      $('[data-titolo]', dlg).textContent = inserimento ? 'Nuovo movimento' : 'Modifica movimento';
      var lDare = inserimento ? ammessoDare : null;
      var lAvere = inserimento ? ammessoAvere : null;
      if (modo === 'nuovo') {
        // Si ripropongono data e conti dell'inserimento precedente (se ancora
        // disponibili e ammessi su quel lato). Il centro di costo parte
        // sempre dal numero 2 (se esiste, altrimenti dal primo).
        var u = ultimo || {};
        campo('data').value = u.data || dataProposta();
        campo('idCapitolo').value = capitoli.indexOf(CAPITOLO_PREDEFINITO) >= 0 ? CAPITOLO_PREDEFINITO : (capitoli[0] || '');
        dare.imposta(dare.esiste(u.dare, ammessoDare) ? u.dare : '', lDare);
        avere.imposta(avere.esiste(u.avere, ammessoAvere) ? u.avere : '', lAvere);
      } else {
        if (modo === 'duplica') campo('id').value = '0';
        dare.imposta(dati.dare, lDare);
        avere.imposta(dati.avere, lAvere);
      }
      $$('input[name="_rapido"]', dlg).forEach(function (r) { r.checked = false; });
      iniziale = istantanea();
      setTimeout(function () { campo('importo').focus(); campo('importo').select(); }, 0);
    });

    $$('input[name="_rapido"]', dlg).forEach(function (r) {
      r.addEventListener('change', function () {
        // Il centro di costo non viene toccato: restano quello impostato.
        dare.imposta(r.getAttribute('data-dare'), inserimento ? ammessoDare : null);
        avere.imposta(r.getAttribute('data-avere'), inserimento ? ammessoAvere : null);
      });
    });

    function annulla() {
      dare.chiudi();
      avere.chiudi();
      // Conferma solo se c'e' qualcosa da perdere.
      if (istantanea() === iniziale) { dlg.close(); return; }
      conferma('Le modifiche non salvate andranno perse. Continuare?', {
        titolo: 'Annullare?', ok: 'SI', distruttivo: true
      }).then(function (ok) { if (ok) dlg.close(); });
    }
    $('[data-annulla]', dlg).addEventListener('click', annulla);
    dlg.addEventListener('richiesta-chiusura', annulla);
    dlg.addEventListener('cancel', function (e) { e.preventDefault(); annulla(); });

    form.addEventListener('submit', function (e) {
      pulisciErrori(form);
      var errori = false;
      var imp = campo('importo');
      if (imp.value.trim() === '') { segnaErrore(imp, "Indicare l'importo"); errori = true; }
      else if (!importoValido(imp.value)) { segnaErrore(imp, 'Importo non valido'); errori = true; }
      else if (Number(normalizzaImporto(imp.value)) <= 0) { segnaErrore(imp, "L'importo deve essere maggiore di zero"); errori = true; }
      var dt = campo('data');
      if (!dt.value) { segnaErrore(dt, 'Indicare una data valida'); errori = true; }
      else if ((dt.min && dt.value < dt.min) || (dt.max && dt.value > dt.max)) {
        segnaErrore(dt, "La data deve essere dentro l'esercizio " + dt.min.slice(0, 4)); errori = true;
      }
      var des = campo('descrizione');
      if (des.value.trim() === '') { segnaErrore(des, 'Indicare una descrizione'); errori = true; }
      if (errori) { e.preventDefault(); return; }
      if (!dare.valore() || !avere.valore()) {
        e.preventDefault();
        avviso('Selezionare sia il conto DARE che il conto AVERE.', true);
        return;
      }
      if (dare.valore() === avere.valore()) {
        e.preventDefault();
        avviso('DARE e AVERE non possono coincidere.', true);
      }
    });
  }

  // -------------------------------------------------------------------------
  // Dialogo movimento rapido (pagina Movimenti rapidi)
  // -------------------------------------------------------------------------

  function initRapido() {
    var dlg = $('#dlg-rapido');
    if (!dlg) return;
    var form = $('form', dlg);
    var conti = leggiJson('dati-conti') || [];
    var dare = new Combo($('[data-combo="dare"]', dlg), conti);
    var avere = new Combo($('[data-combo="avere"]', dlg), conti);
    function campo(n) { return form.elements.namedItem(n); }

    dlg.addEventListener('apertura', function (e) {
      var dati = e.detail.dati || {};
      // Stessi conti ammessi su ciascun lato del dialogo della prima nota.
      dare.imposta(dati.dare || '', ammessoDare);
      avere.imposta(dati.avere || '', ammessoAvere);
    });
    dlg.addEventListener('close', function () { dare.chiudi(); avere.chiudi(); });

    form.addEventListener('submit', function (e) {
      pulisciErrori(form);
      var et = campo('etichetta');
      var ord = campo('ordine');
      var errori = false;
      if (et.value.trim() === '') { segnaErrore(et, "Indicare l'etichetta"); errori = true; }
      if (ord.value.trim() !== '' && !/^\d{1,6}$/.test(ord.value.trim())) { segnaErrore(ord, 'Numero intero'); errori = true; }
      if (errori) { e.preventDefault(); return; }
      if (!dare.valore() || !avere.valore()) {
        e.preventDefault();
        avviso('Selezionare sia il conto DARE che il conto AVERE.', true);
        return;
      }
      if (dare.valore() === avere.valore()) {
        e.preventDefault();
        avviso('DARE e AVERE non possono coincidere.', true);
      }
    });
  }

  // -------------------------------------------------------------------------
  // Avvio
  // -------------------------------------------------------------------------

  function avvia() {
    aggiornaVoceTema();
    aggiornaComprimi();
    initTabelle();
    initInvioAutomatico();
    initDialoghi();
    initMovimento();
    initRapido();
    var flash = leggiJson('dati-flash') || [];
    if (flash.length) {
      var errore = flash.some(function (f) { return f.errore; });
      avviso(flash.map(function (f) { return f.testo; }).join(' - '), errore);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', avvia);
  else avvia();
})();
