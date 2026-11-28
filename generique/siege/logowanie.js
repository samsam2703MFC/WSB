/* logowanie.js — page « Logowanie » du siège : « + Dodaj osobę » ajoute une ligne vide au
   tableau des comptes d'un sklep (sans ce script, la page garde toujours une ligne vide). */
document.addEventListener('click', function (e) {
  var b = e.target.closest && e.target.closest('[data-dodaj]');
  if (!b) return;
  var tb = b.closest('form').querySelector('.konta-tab tbody');
  var wzor = tb.querySelector('tr:last-child');
  if (!wzor) return;
  var tr = wzor.cloneNode(true);
  var i = tb.querySelectorAll('tr').length;
  tr.querySelectorAll('input, select').forEach(function (el) {
    el.name = el.name.replace(/\[\d+\]/, '[' + i + ']');
    if (el.tagName === 'SELECT') el.selectedIndex = 0;
    else if (el.type === 'checkbox') el.checked = false;
    else el.value = '';
  });
  var usun = tr.querySelector('.usun');
  if (usun) usun.remove();
  tb.appendChild(tr);
  tr.querySelector('input').focus();
});
