(() => {
  'use strict';
  const marker = '<div data-actshare-rich="1">';
  const editors = new Map();
  function sanitize(html) {
    const fragment = DOMPurify.sanitize(html, {
      ALLOWED_TAGS: ['div', 'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'span', 'ol', 'ul', 'li', 'a', 'blockquote', 'h1', 'h2', 'h3'],
      ALLOWED_ATTR: ['style', 'class', 'href', 'data-list'], RETURN_DOM_FRAGMENT: true
    });
    fragment.querySelectorAll('*').forEach(el => {
      const styles = el.style;
      if (styles) {
        const allowed = ['color', 'background-color', 'font-size', 'font-family', 'text-align'];
        [...styles].forEach(name => { if (!allowed.includes(name)) styles.removeProperty(name); });
      }
      if (el.hasAttribute('class')) {
        el.className = el.className.split(/\s+/).filter(c => /^ql-(align-(center|right|justify)|indent-[1-8]|direction-rtl)$/.test(c)).join(' ');
      }
    });
    return fragment;
  }
  window.ActShareRich = {
    isRich: value => String(value).includes(marker),
    render: value => sanitize(value),
    refresh: () => editors.forEach((q, field) => field.setRichValue(field.value)),
    focus: field => editors.get(field)?.focus()
  };
  function enhance(root) {
    editors.forEach((q, field) => { if (!field.isConnected) editors.delete(field); });
    root.querySelectorAll('[data-rich-text]').forEach(field => {
      if (editors.has(field)) return;
      const wrapper = document.createElement('div'); wrapper.className = 'rich-field';
      const host = document.createElement('div'); wrapper.append(host); field.after(wrapper);
      const Font = Quill.import('attributors/style/font');
      Font.whitelist = ['Arial', 'Georgia', 'Verdana', 'Tahoma', 'Times New Roman'];
      Quill.register(Font, true);
      const Size = Quill.import('attributors/style/size');
      Size.whitelist = ['12px', '14px', '16px', '18px', '24px', '32px']; Quill.register(Size, true);
      // Por padrão o Quill grava cor/destaque como classe (ql-color-*), que o
      // sanitize() acima não reconhece e descarta — forçando o estilo inline
      // (style="color:...") para sobreviver à sanitização ao exibir o texto
      // fora do editor (página pública, outras telas do admin).
      Quill.register(Quill.import('attributors/style/color'), true);
      Quill.register(Quill.import('attributors/style/background'), true);
      const q = new Quill(host, { theme: 'snow', placeholder: field.placeholder || 'Digite o texto...',
        modules: { toolbar: [[{ font: Font.whitelist }, { size: Size.whitelist }],
          ['bold', 'italic', 'underline', 'strike'], [{ color: [] }, { background: [] }],
          [{ align: [] }, { list: 'ordered' }, { list: 'bullet' }], ['link', 'clean']] }
      });
      editors.set(field, q);
      if (field.dataset.richColor) {
        q.on('selection-change', range => {
          if (range && q.getText().trim() === '') q.format('color', field.dataset.richColor);
        });
      }
      const descriptor = Object.getOwnPropertyDescriptor(field instanceof HTMLTextAreaElement ? HTMLTextAreaElement.prototype : HTMLInputElement.prototype, 'value');
      let loading = false;
      field.setRichValue = value => {
        loading = true;
        const holder = document.createElement('div');
        if (window.ActShareRich.isRich(value)) holder.append(sanitize(value));
        else if (window.ActShareFormat) holder.append(window.ActShareFormat(value));
        else holder.textContent = value;
        q.setContents(q.clipboard.convert({ html: holder.innerHTML }), 'silent');
        loading = false;
      };
      Object.defineProperty(field, 'value', {
        get() { return descriptor.get.call(this); },
        set(value) { descriptor.set.call(this, value); this.setRichValue(String(value ?? '')); }
      });
      field.setRichValue(field.value);
      q.on('text-change', () => {
        if (loading) return;
        const value = q.getText().trim() ? marker + q.getSemanticHTML() + '</div>' : '';
        descriptor.set.call(field, value);
        field.dispatchEvent(new Event('input', { bubbles: true }));
      });
      const required = field.required; field.required = false; field.hidden = true;
      field.closest('form')?.addEventListener('submit', event => {
        if (required && !q.getText().trim()) {
          event.preventDefault(); event.stopImmediatePropagation();
          q.focus(); host.setAttribute('aria-invalid', 'true');
          const error = document.createElement('p'); error.className = 'text-red-600 text-xs'; error.textContent = 'Preencha este texto antes de salvar.';
          if (!wrapper.querySelector('.text-red-600')) wrapper.append(error);
        } else { host.removeAttribute('aria-invalid'); wrapper.querySelector('.text-red-600')?.remove(); }
      }, true);
      field.closest('form')?.addEventListener('reset', () => queueMicrotask(() => field.setRichValue(field.value)));
      wrapper.querySelectorAll('.ql-toolbar button, .ql-picker').forEach(control => {
        const labels = { bold: 'Negrito', italic: 'Itálico', underline: 'Sublinhado', strike: 'Tachado', color: 'Cor do texto', background: 'Cor de destaque', font: 'Fonte', size: 'Tamanho', align: 'Alinhamento', list: 'Lista', link: 'Inserir link', clean: 'Limpar formatação' };
        const key = Object.keys(labels).find(k => control.classList.contains('ql-' + k));
        if (key) { control.title = labels[key]; control.setAttribute('aria-label', labels[key]); }
      });
    });
  }
  function start() {
    enhance(document.body);
    document.addEventListener('click', event => {
      const button = event.target.closest('button');
      const modal = button?.closest('#modal-pergunta, #modal-exame-perguntas, #modal-perguntas-satisfacao');
      if (!modal || modal.id === 'modal-pergunta') return;
      const action = button.getAttribute('onclick') || '';
      if (!action.includes("classList.add('hidden')") && !button.classList.contains('dialog-close')) return;
      const selector = modal.id === 'modal-exame-perguntas' ? '#exame-pergunta-texto, #exame-pergunta-justificativa, .exame-alt-texto' : '#nova-pergunta-satisfacao-texto';
      if ([...modal.querySelectorAll(selector)].some(field => field.value.trim()) && !confirm('Há uma pergunta não salva. Fechar e descartar apenas essa edição? As perguntas salvas serão mantidas.')) {
        event.preventDefault(); event.stopImmediatePropagation();
      }
    }, true);
    new MutationObserver(() => enhance(document.body)).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
