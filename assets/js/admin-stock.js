/*
 * FreshSupply admin, the Stock screen: the form asks only for what the chosen kind of entry needs,
 * and says what will be made on each unit before saving.
 */
(function () {
  'use strict';
  var form = document.getElementById('stForm');
  if (!form) return;
  var $ = function (id) { return document.getElementById(id); };
  var veg = $('stVeg'), cost = $('stCost'), price = $('stPrice');

  function chosen() { var o = veg.options[veg.selectedIndex]; return o && o.value ? o.dataset : null; }
  function kind() { var k = form.querySelector('input[name="kind"]:checked'); return k ? k.value : ''; }

  function hint() {
    var el = $('stHint'), d = chosen(), k = kind(), text = '', bad = false;
    // a sale off the website is money taken, not waste: it belongs in an order
    if (d && k === 'wasted') text = (d.stock === '' ? 'This vegetable is not counted.' : d.stock + ' ' + d.unit + ' in stock.') + ' Sold it outside the website? Enter a phone order instead, so the money is counted.';
    else if (d && cost && price) {
      var c = parseFloat(cost.value), p = parseFloat(price.value);
      if (p > 0 && c >= 0) {
        bad = p < c;
        text = bad ? 'You would lose ₹' + +(c - p).toFixed(2) + ' on every ' + d.unit + '.'
                   : 'You make ₹' + +(p - c).toFixed(2) + ' on every ' + d.unit + ' (' + Math.round((p - c) / p * 100) + '% of the price).';
      }
      if (k === 'counted') text = (text ? text + ' ' : '') + (cost.value === '' ? 'Leave the buying price empty for a normal count.' : 'Saved as opening stock at this price.') + ' Leave out what is already set aside for orders.';
    } else if (d && k === 'counted') text = 'Type what is free to sell now.';
    el.textContent = text;
    el.classList.toggle('bad', bad);
  }

  function paint() {
    var k = kind(), d = chosen();
    $('stQtyLabel').textContent = (k === 'bought' ? 'Quantity bought' : k === 'wasted' ? 'Quantity thrown away' : 'Quantity you have') + (d ? ' (' + d.unit + ')' : '');
    form.querySelectorAll('.st-money').forEach(function (el) { el.hidden = k === 'wasted'; });
    if (cost) {
      cost.required = k === 'bought';
      $('stCostLabel').textContent = 'Buying price' + (d ? ' per ' + d.unit : '');
    }
    // the choice to stop orders only matters for a vegetable that is not counted yet
    $('stLimit').hidden = !(k === 'bought' && d && d.stock === '');
    hint();
  }

  function pickVeg() {
    var d = chosen();
    if (d && price) price.value = d.price;
    if (cost) cost.value = '';
    paint();
  }

  veg.addEventListener('change', pickVeg);
  form.addEventListener('change', function (e) { if (e.target.name === 'kind') paint(); });
  form.addEventListener('input', hint);
  document.querySelectorAll('[data-pick]').forEach(function (b) {
    b.addEventListener('click', function () {
      veg.value = b.dataset.pick;
      pickVeg();
      form.scrollIntoView({ block: 'start' });
      $('stQty').focus({ preventScroll: true });
    });
  });
  if (chosen() && price && price.value === '') price.value = chosen().price;
  paint();
})();
