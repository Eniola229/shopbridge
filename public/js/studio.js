(function () {
  var form = document.getElementById('st');
  if (!form) return;
  var chips = document.getElementById('st-chips'), count = document.getElementById('st-count');
  var shapes = Array.prototype.slice.call(form.querySelectorAll('[name="shapes[]"]'));
  function paint() {
    var on = shapes.filter(function (b) { return b.checked; });
    if (count) count.textContent = on.length;
    shapes.forEach(function (b) { b.disabled = !b.checked && on.length >= 4; });
    chips.textContent = '';
    var words = Array.prototype.map.call(form.querySelectorAll('[data-chip]:checked, select'), function (x) { return x.dataset.chip || x.options[x.selectedIndex].text; });
    words.concat(on.map(function (b) { return b.value; })).forEach(function (w) {
      var s = document.createElement('span'); s.textContent = w; chips.appendChild(s);
    });
  }
  form.addEventListener('change', paint);
  form.addEventListener('reset', function () { setTimeout(paint); });
  document.getElementById('st-random').addEventListener('click', function () {
    var names = {};
    form.querySelectorAll('input[type=radio]').forEach(function (r) { if (r.name !== 'preset') (names[r.name] = names[r.name] || []).push(r); });
    Object.keys(names).forEach(function (n) { names[n][Math.floor(Math.random() * names[n].length)].checked = true; });
    paint();
  });
  paint();
  // Refresh while pictures are being made, but never over something being typed.
  if (document.querySelector('[data-pending]')) setInterval(function () {
    var box = form.querySelector('textarea');
    if (!box.value && document.activeElement !== box) location.reload();
  }, 10000);
})();
