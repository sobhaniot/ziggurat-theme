(function () {
  'use strict';
  function projectSearchKey(value) {
    return value.toLowerCase().replace(/ي|ى/g, 'ی').replace(/ك/g, 'ک')
      .replace(/[-‐‑–—\u200c\s]+/g, ' ').trim();
  }

  var nextProjectPicker = 0;

  function setupProjectSearch(root) {
    root.querySelectorAll('select[data-project-options]').forEach(function (select) {
      if (select.dataset.projectSearchReady) return;
      select.dataset.projectSearchReady = '1';
      var picker = document.createElement('span');
      picker.className = 'inventory-project-picker';
      var search = document.createElement('input');
      search.type = 'search';
      search.id = select.id || 'inventory-project-picker-' + (++nextProjectPicker);
      select.removeAttribute('id');
      search.placeholder = select.options[0].textContent;
      search.setAttribute('aria-label', 'پروژه');
      search.setAttribute('role', 'combobox');
      search.setAttribute('aria-autocomplete', 'list');
      search.setAttribute('aria-expanded', 'false');
      search.setAttribute('data-project-search', '');
      search.autocomplete = 'off';
      search.required = select.required;
      select.required = false;

      var list = document.createElement('span');
      list.id = search.id + '-options';
      list.className = 'inventory-project-picker__options';
      list.setAttribute('role', 'listbox');
      list.hidden = true;
      search.setAttribute('aria-controls', list.id);
      select.before(picker);
      picker.append(search, list);
      select.hidden = true;
      select.style.display = 'none';
      var choices = Array.from(select.options);
      var matches = [];
      var active = -1;

      function highlight(index) {
        active = index;
        Array.from(list.children).forEach(function (option, position) {
          option.classList.toggle('is-active', position === index);
        });
        if (index < 0) {
          search.removeAttribute('aria-activedescendant');
          return;
        }
        search.setAttribute('aria-activedescendant', list.children[index].id);
        list.children[index].scrollIntoView({ block: 'nearest' });
      }

      function render(query) {
        var terms = projectSearchKey(query).split(' ').filter(Boolean);
        matches = choices.filter(function (option) {
          if (option.disabled || (!option.value && (search.required || terms.length))) return false;
          var title = projectSearchKey(option.textContent);
          return terms.every(function (term) { return title.includes(term); });
        });
        list.replaceChildren();
        matches.forEach(function (choice, index) {
          var option = document.createElement('span');
          option.id = list.id + '-' + index;
          option.dataset.projectIndex = index;
          option.setAttribute('role', 'option');
          option.setAttribute('aria-selected', String(choice.value === select.value));
          option.textContent = choice.textContent;
          list.append(option);
        });
        if (!matches.length) {
          var empty = document.createElement('span');
          empty.textContent = 'پروژه‌ای پیدا نشد';
          list.append(empty);
        }
        list.hidden = false;
        search.setAttribute('aria-expanded', 'true');
        highlight(-1);
      }

      function close() {
        list.hidden = true;
        search.setAttribute('aria-expanded', 'false');
        search.removeAttribute('aria-activedescendant');
        search.value = select.value ? select.selectedOptions[0].textContent : '';
      }

      function choose(index) {
        if (!matches[index]) return;
        var changed = select.value !== matches[index].value;
        select.value = matches[index].value;
        close();
        if (changed) select.dispatchEvent(new Event('change', { bubbles: true }));
      }

      search.addEventListener('focus', function () { search.select(); render(''); });
      search.addEventListener('click', function () { if (list.hidden) { search.select(); render(''); } });
      search.addEventListener('input', function () { render(search.value); });
      search.addEventListener('blur', close);
      search.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !list.hidden) {
          event.preventDefault();
          close();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
          event.preventDefault();
          if (list.hidden) render('');
          if (!matches.length) return;
          var next = event.key === 'ArrowDown' ? active + 1 : (active < 0 ? matches.length - 1 : active - 1);
          highlight((next + matches.length) % matches.length);
        } else if (event.key === 'Enter' && !list.hidden) {
          event.preventDefault();
          choose(active < 0 ? 0 : active);
        }
      });
      list.addEventListener('mousedown', function (event) { event.preventDefault(); });
      list.addEventListener('click', function (event) {
        var option = event.target.closest('[data-project-index]');
        if (!option) return;
        event.preventDefault();
        choose(Number(option.dataset.projectIndex));
      });
      close();
    });
  }

  function initializeInventory(root) {
  setupProjectSearch(root || document);
  (root || document).querySelectorAll('[data-inventory-dependent]').forEach(function (group) {
    if (group.dataset.inventoryDependentReady === '1') return;
    group.dataset.inventoryDependentReady = '1';
    var category = group.querySelector('[data-inventory-category]');
    var product = group.querySelector('[data-inventory-product]');
    if (!category || !product) return;
    var options = Array.from(product.querySelectorAll('option[data-category-id]')).map(function (option) {
      return { value: option.value, label: option.textContent, category: option.dataset.categoryId, selected: option.selected };
    });
    function syncProducts() {
      var oldValue = product.value;
      var selectedFromServer = options.find(function (option) { return option.selected; });
      product.innerHTML = '';
      var placeholder = document.createElement('option');
      placeholder.value = '';
      placeholder.textContent = category.value ? 'انتخاب کالا' : 'ابتدا دسته را انتخاب کنید';
      product.appendChild(placeholder);
      options.filter(function (option) { return option.category === category.value; }).forEach(function (item) {
        var option = document.createElement('option');
        option.value = item.value;
        option.textContent = item.label;
        product.appendChild(option);
      });
      if (oldValue && product.querySelector('option[value="' + CSS.escape(oldValue) + '"]')) product.value = oldValue;
      else if (selectedFromServer && selectedFromServer.category === category.value) product.value = selectedFromServer.value;
      product.disabled = !category.value;
    }
    category.addEventListener('change', syncProducts);
    syncProducts();

    var action = group.querySelector('[data-inventory-action]');
    var project = group.querySelector('[data-inventory-project]');
    if (action && project) {
      function syncProject() {
        if (action.value === 'add') project.value = '';
        project.disabled = action.value === 'add';
        var search = group.querySelector('[data-project-search]');
        if (search) {
          search.disabled = project.disabled;
          if (project.disabled) search.value = '';
        }
      }
      action.addEventListener('change', syncProject);
      syncProject();
    }

    if (group.matches('form[data-inventory-auto-filter]')) {
      var filterTimer = null;
      group.addEventListener('change', function (event) {
        if (!event.target.matches('select, input[type="checkbox"], input[type="radio"]')) return;
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
          if (!group.isConnected) return;
          if (typeof group.requestSubmit === 'function') group.requestSubmit();
          else group.submit();
        }, 80);
      });
    }
  });
  }
  initializeInventory(document);
  document.addEventListener('zigurat:panel-updated', function (event) { initializeInventory(event.detail && event.detail.root ? event.detail.root : document); });
}());
