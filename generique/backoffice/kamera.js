/* ============================================================================
   kamera.js — lire un code EAN avec l'appareil photo du téléphone.
   Partagé par skaner.php et pakowanie.php.

   Deux façons, choisies selon ce que le navigateur permet :

   1. « 📷 Zdjęcie kodu » — MARCHE PARTOUT, iPhone compris, en http comme en
      https : le champ fichier ouvre l'appareil photo (capture="environment"),
      on photographie le code, la page le lit dans la photo. Pas besoin du flux
      vidéo, que les navigateurs refusent sur une adresse http (http://<IP>/…).

   2. « 🎥 Skanuj na żywo » — seulement sur une adresse https (contexte
      sécurisé) : la vidéo défile, le code est lu dès qu'il passe devant.

   Le décodage : BarcodeDetector quand le navigateur l'a (Chrome / Android),
   sinon ZXing (_vendor/zxing.min.js, licence MIT), chargé à la première
   utilisation seulement — 330 Ko qu'on ne fait pas payer à qui scanne au
   lecteur USB.
   ============================================================================ */
(function () {
  var FORMATS_BD = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'itf', 'code_128'];
  var zxingPromesse = null;

  // BarcodeDetector SEULEMENT s'il sait lire l'EAN-13. Sur un Android sans le
  // module Google, ou sur un ordinateur, l'objet existe mais sa liste de formats
  // est vide : il répondait « rien » à chaque image et la vidéo ne lisait jamais.
  var bdFormats = null;
  function bdPret() {
    if (!('BarcodeDetector' in window)) return Promise.resolve(false);
    if (bdFormats) return Promise.resolve(bdFormats.indexOf('ean_13') >= 0);
    var lf = window.BarcodeDetector.getSupportedFormats ? window.BarcodeDetector.getSupportedFormats() : Promise.resolve(FORMATS_BD);
    return Promise.resolve(lf).then(function (f) { bdFormats = f || []; return bdFormats.indexOf('ean_13') >= 0; },
                                    function () { bdFormats = []; return false; });
  }
  function nouveauBd() {
    return new window.BarcodeDetector({ formats: FORMATS_BD.filter(function (f) { return (bdFormats || []).indexOf(f) >= 0; }) });
  }

  function chargeZxing() {
    if (window.ZXing) return Promise.resolve(window.ZXing);
    if (zxingPromesse) return zxingPromesse;
    zxingPromesse = new Promise(function (ok, ko) {
      var s = document.createElement('script');
      s.src = '_vendor/zxing.min.js';
      s.onload = function () { window.ZXing ? ok(window.ZXing) : ko(new Error('ZXing')); };
      s.onerror = function () { zxingPromesse = null; ko(new Error('ZXing')); };
      document.head.appendChild(s);
    });
    return zxingPromesse;
  }

  function indices(Z) {
    var h = new Map();
    var F = Z.BarcodeFormat;
    h.set(Z.DecodeHintType.POSSIBLE_FORMATS, [F.EAN_13, F.EAN_8, F.UPC_A, F.UPC_E, F.ITF, F.CODE_128]);
    h.set(Z.DecodeHintType.TRY_HARDER, true);
    return h;
  }

  // UN CODE UN PEU FLOU (mise au point, bougé) : ZXing le rate. On lit donc
  // l'image telle quelle, puis accentuée deux fois en largeur — un EAN ne
  // change qu'en largeur, on renforce l'écart entre une barre et son voisinage.
  // Mesuré sur 27 images (taille, inclinaison, flou) : 13 lues → 19.
  function gris(c) {
    var d = c.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, c.width, c.height).data;
    var n = c.width * c.height, g = new Uint8ClampedArray(n);
    for (var i = 0, j = 0; i < n; i++, j += 4) g[i] = (d[j] * 77 + d[j + 1] * 150 + d[j + 2] * 29) >> 8;
    return g;
  }
  function nettete(g, w, h, r, a) {
    var o = new Uint8ClampedArray(g.length);
    for (var y = 0; y < h; y++) {
      var b0 = y * w, s = 0, x;
      for (x = -r; x <= r; x++) s += g[b0 + Math.min(w - 1, Math.max(0, x))];
      for (x = 0; x < w; x++) {
        var v = g[b0 + x];
        o[b0 + x] = v + a * (v - s / (2 * r + 1));
        s += g[b0 + Math.min(w - 1, x + r + 1)] - g[b0 + Math.max(0, x - r)];
      }
    }
    return o;
  }
  function decodeToile(Z, lecteur, c) {
    var w = c.width, h = c.height, g = gris(c);
    var essais = [function () { return g; }, function () { return nettete(g, w, h, 3, 1.5); }, function () { return nettete(g, w, h, 6, 3); }];
    for (var i = 0; i < essais.length; i++) {
      try {
        var r = lecteur.decode(new Z.BinaryBitmap(new Z.HybridBinarizer(new Z.RGBLuminanceSource(essais[i](), w, h))));
        if (r && r.getText()) return r.getText();
      } catch (e) { /* pas lu à cette passe */ } finally { try { lecteur.reset(); } catch (e) {} }
    }
    return '';
  }

  // Une photo de téléphone fait 12 Mpx : on la réduit, et on essaie aussi
  // tournée d'un quart (code photographié de travers, photo en portrait).
  function toile(img, max, tourne) {
    var w = img.naturalWidth || img.width, h = img.naturalHeight || img.height;
    var k = Math.min(1, max / Math.max(w, h));
    var W = Math.round(w * k), H = Math.round(h * k);
    var c = document.createElement('canvas');
    c.width = tourne ? H : W; c.height = tourne ? W : H;
    var x = c.getContext('2d');
    if (tourne) { x.translate(H, 0); x.rotate(Math.PI / 2); }
    x.drawImage(img, 0, 0, W, H);
    return c;
  }

  function lisPhotoZxing(img) {
    return chargeZxing().then(function (Z) {
      var lecteur = new Z.MultiFormatReader();
      lecteur.setHints(indices(Z));
      var essais = [[1600, false], [1600, true], [1000, false], [1000, true], [2400, false]];
      for (var i = 0; i < essais.length; i++) {
        var t = decodeToile(Z, lecteur, toile(img, essais[i][0], essais[i][1]));
        if (t) return t;
      }
      return '';
    });
  }

  function lisPhoto(fichier) {
    return new Promise(function (ok, ko) {
      var url = URL.createObjectURL(fichier), img = new Image();
      img.onload = function () {
        var fini = function (t) { URL.revokeObjectURL(url); ok(t || ''); };
        bdPret().then(function (bd) {
          if (bd) {
            nouveauBd().detect(img)
              .then(function (k) { return k.length ? k[0].rawValue : lisPhotoZxing(img); })
              .then(fini, function () { lisPhotoZxing(img).then(fini, function () { fini(''); }); });
          } else {
            lisPhotoZxing(img).then(fini, function (e) { URL.revokeObjectURL(url); ko(e); });
          }
        });
      };
      img.onerror = function () { URL.revokeObjectURL(url); ko(new Error('obraz')); };
      img.src = url;
    });
  }

  /**
   * Branche les boutons d'une page.
   * o = { zdjecie: bouton, naZywo: bouton, wideo: <video>, kod: function(texte), blad: function(message) }
   */
  window.wsmKamera = function (o) {
    // 1. La photo : toujours proposée.
    var plik = document.createElement('input');
    plik.type = 'file'; plik.accept = 'image/*'; plik.setAttribute('capture', 'environment');
    plik.style.display = 'none';
    document.body.appendChild(plik);
    o.zdjecie.hidden = false;
    o.zdjecie.addEventListener('click', function () { plik.value = ''; plik.click(); });
    plik.addEventListener('change', function () {
      var f = plik.files && plik.files[0];
      if (!f) return;
      var etiquette = o.zdjecie.textContent;
      o.zdjecie.disabled = true; o.zdjecie.textContent = '⏳ Czytam kod…';
      lisPhoto(f).then(function (t) {
        var k = (t || '').replace(/\D+/g, '');
        if (k) o.kod(k);
        else o.blad('Nie widzę kodu na zdjęciu. Zrób zdjęcie z bliska, kod poziomo, ostro i bez odblasku.');
      }, function () {
        o.blad('Nie udało się odczytać zdjęcia. Spróbuj jeszcze raz.');
      }).then(function () { o.zdjecie.disabled = false; o.zdjecie.textContent = etiquette; });
    });

    // 2. La vidéo en direct : seulement en contexte sécurisé (https).
    if (!o.naZywo || !o.wideo) return;
    if (!(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia)) return;
    o.naZywo.hidden = false;
    // LA VIDÉO, LUE IMAGE PAR IMAGE PAR NOTRE BOUCLE. Le lecteur vidéo tout
    // fait de ZXing ne démarrait pas toujours (Safari / iPhone : « video
    // already playing », puis plus rien) : la caméra s'ouvrait, aucun code
    // n'était lu. On prend donc nous-mêmes une image toutes les 250 ms et on
    // la décode comme une photo — le même lecteur que « Zdjęcie kodu », qui marche.
    var flux = null, dernier = '', quand = 0, toileV = null;
    function trouve(t) {
      var k = (t || '').replace(/\D+/g, '');
      // Le même code vu en continu ne compte qu'une fois par 1,5 s.
      if (k && (k !== dernier || Date.now() - quand > 1500)) { dernier = k; quand = Date.now(); o.kod(k); }
    }
    function arrete() {
      if (flux) { flux.getTracks().forEach(function (t) { t.stop(); }); flux = null; }
      try { o.wideo.pause(); o.wideo.srcObject = null; } catch (e) {}
      o.wideo.style.display = 'none'; o.naZywo.textContent = '🎥 Skanuj na żywo';
    }
    function lecteurZx() {
      return chargeZxing().then(function (Z) { var r = new Z.MultiFormatReader(); r.setHints(indices(Z)); return { Z: Z, r: r }; });
    }
    function decodeZx(L, c) { return decodeToile(L.Z, L.r, c); }
    function boucle(L) {
      if (!flux) return;
      var v = o.wideo;
      if (v.readyState < 2 || !v.videoWidth) { setTimeout(function () { boucle(L); }, 150); return; }
      if (L.bd) {
        L.bd.detect(v).then(function (k) { L.err = 0; if (k.length) trouve(k[0].rawValue); },
                            function () { L.err = (L.err || 0) + 1; })
          .then(function () {
            // Le détecteur intégré refuse les images : on passe à ZXing.
            if (L.err > 5) return lecteurZx().then(function (Z) { setTimeout(function () { boucle(Z); }, 100); });
            setTimeout(function () { boucle(L); }, 200);
          });
        return;
      }
      // Une image sur deux : le flux entier réduit à 1280 px (le code n'importe
      // où) ; l'autre : le CENTRE de l'image en pleine résolution — là où l'on
      // vise, avec deux fois plus de pixels par barre (code petit ou un peu flou).
      toileV = toileV || document.createElement('canvas');
      var W = v.videoWidth, H = v.videoHeight, cx = toileV.getContext('2d', { willReadFrequently: true });
      L.n = (L.n || 0) + 1;
      if (L.n % 2) {
        var k = Math.min(1, 1280 / W);
        toileV.width = Math.round(W * k); toileV.height = Math.round(H * k);
        cx.drawImage(v, 0, 0, toileV.width, toileV.height);
      } else {
        var cw = Math.round(W * 0.7), ch = Math.round(H * 0.5), z = Math.min(1, 1600 / cw);
        toileV.width = Math.round(cw * z); toileV.height = Math.round(ch * z);
        cx.drawImage(v, Math.round((W - cw) / 2), Math.round((H - ch) / 2), cw, ch, 0, 0, toileV.width, toileV.height);
      }
      var t = decodeZx(L, toileV);
      if (t) trouve(t);
      setTimeout(function () { boucle(L); }, 200);
    }
    o.naZywo.addEventListener('click', function () {
      if (flux) { arrete(); return; }
      o.naZywo.textContent = '■ Zatrzymaj';
      o.wideo.style.display = 'block';
      navigator.mediaDevices.getUserMedia({ audio: false,
        video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } } })
        .then(function (s) {
          flux = s; o.wideo.srcObject = s;
          o.wideo.setAttribute('playsinline', ''); o.wideo.muted = true;
          // L'autofocus continu, là où l'appareil le propose : un code net se lit du premier coup.
          var tr = s.getVideoTracks()[0];
          try {
            var cap = tr && tr.getCapabilities ? tr.getCapabilities() : {};
            if (cap.focusMode && cap.focusMode.indexOf('continuous') >= 0) tr.applyConstraints({ advanced: [{ focusMode: 'continuous' }] }).catch(function () {});
          } catch (e) {}
          var lecture = o.wideo.play(); if (lecture && lecture.catch) lecture.catch(function () {});
          return bdPret().then(function (bd) { return bd ? { bd: nouveauBd(), err: 0 } : lecteurZx(); });
        })
        .then(function (L) { boucle(L); })
        .catch(function () { arrete(); o.blad('Brak dostępu do aparatu — zezwól przeglądarce na użycie aparatu.'); });
    });
  };

  /**
   * Un champ « code EAN » de formulaire (fiche produit) : un bouton 📷 à côté
   * remplit le champ avec le code lu sur la photo — et la vidéo en direct en https.
   */
  window.wsmKameraPole = function (champ) {
    if (!champ || champ.disabled || champ.dataset.kamera) return;
    champ.dataset.kamera = '1';
    var boite = document.createElement('span'); boite.className = 'kamera-pole';
    var zd = document.createElement('button'); zd.type = 'button'; zd.hidden = true; zd.textContent = '📷 Zeskanuj aparatem';
    var nz = document.createElement('button'); nz.type = 'button'; nz.hidden = true; nz.textContent = '🎥 Skanuj na żywo';
    var wi = document.createElement('video'); wi.setAttribute('playsinline', ''); wi.muted = true;
    wi.style.cssText = 'display:none;width:100%;max-height:220px;border-radius:10px;margin-top:6px;background:#000;object-fit:cover';
    var info = document.createElement('small'); info.className = 'kamera-info';
    boite.appendChild(zd); boite.appendChild(nz);
    champ.insertAdjacentElement('afterend', boite);
    boite.insertAdjacentElement('afterend', wi);
    wi.insertAdjacentElement('afterend', info);
    window.wsmKamera({ zdjecie: zd, naZywo: nz, wideo: wi,
      kod: function (k) {
        champ.value = k; info.textContent = '✓ Odczytano kod ' + k + ' — zapisz produkt.'; info.style.color = '';
        champ.dispatchEvent(new Event('input', { bubbles: true })); champ.dispatchEvent(new Event('change', { bubbles: true }));
        if (wi.style.display !== 'none') nz.click();
      },
      blad: function (m) { info.textContent = m; info.style.color = 'var(--danger, #b42318)'; } });
  };
})();
