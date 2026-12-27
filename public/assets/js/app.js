// Progressive enhancement only — every core flow works without JS.
(function () {
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.getElementById('main-nav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  var toast = document.querySelector('[data-toast]');
  function showToast(message) {
    if (!toast) return;
    toast.textContent = message;
    toast.hidden = false;
    setTimeout(function () { toast.hidden = true; }, 2600);
  }

  document.querySelectorAll('[data-add-to-cart]').forEach(function (form) {
    form.addEventListener('submit', function () {
      showToast('Adding to cart…');
    });
  });

  document.querySelectorAll('[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!window.confirm(form.getAttribute('data-confirm'))) {
        event.preventDefault();
      }
    });
  });

  document.querySelectorAll('[data-print]').forEach(function (button) {
    button.addEventListener('click', function () { window.print(); });
  });

  // Debounced catalog search: submit the filter form shortly after typing stops.
  var search = document.querySelector('[data-search-input]');
  if (search && search.form) {
    var timer = null;
    search.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () { search.form.requestSubmit(); }, 700);
    });
  }
})();
