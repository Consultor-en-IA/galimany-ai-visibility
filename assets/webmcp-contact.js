(function () {
  'use strict';

  var cfg = window.GAV_WEBMCP || window.MAIVMSET || {};
  var siteName = clean(cfg.siteName) || clean(document.title) || 'this website';
  var docLang = (document.documentElement.getAttribute('lang') || 'en').toLowerCase();
  var attempts = 0;
  var observer = null;

  function clean(v) {
    return String(v || '').replace(/\s+/g, ' ').trim();
  }

  function esc(v) {
    return window.CSS && CSS.escape ? CSS.escape(v) : String(v).replace(/([ #;?%&,.+*~\\':"!^$[\]()=>|/@])/g, '\\$1');
  }

  function langKey() {
    if (/^ca\b/.test(docLang)) return 'ca';
    if (/^es\b/.test(docLang)) return 'es';
    return 'en';
  }

  var STRINGS = {
    en: {
      email: 'Email address used to reply to the inquiry.',
      phone: 'Contact phone number.',
      name: 'Name of the person contacting ' + siteName + '.',
      subject: 'Subject or main reason for the inquiry.',
      message: 'Message describing the request, context, or project.',
      consent: 'Consent or privacy confirmation required before submission.',
      fallback: 'Field requested by the contact form of ' + siteName + '.',
      aria: 'Contact form for ' + siteName,
      toolDesc: 'Contact ' + siteName + '. The agent can fill the form fields, but the user always confirms submission.'
    },
    es: {
      email: 'Dirección de correo electrónico para responder a la consulta.',
      phone: 'Número de teléfono de contacto.',
      name: 'Nombre de la persona que contacta con ' + siteName + '.',
      subject: 'Asunto o motivo principal de la consulta.',
      message: 'Mensaje con el contexto, necesidad o proyecto que se quiere comentar.',
      consent: 'Confirmación de privacidad o consentimiento requerida antes del envío.',
      fallback: 'Dato solicitado por el formulario de contacto de ' + siteName + '.',
      aria: 'Formulario de contacto de ' + siteName,
      toolDesc: 'Contacta con ' + siteName + '. El agente puede rellenar los campos, pero el usuario confirma el envío.'
    },
    ca: {
      email: 'Adreça de correu electrònic per respondre a la consulta.',
      phone: 'Número de telèfon de contacte.',
      name: 'Nom de la persona que contacta amb ' + siteName + '.',
      subject: 'Assumpte o motiu principal de la consulta.',
      message: 'Missatge amb el context, necessitat o projecte que es vol comentar.',
      consent: 'Confirmació del consentiment o acceptació requerida abans de l’enviament.',
      fallback: 'Dada sol·licitada pel formulari de contacte de ' + siteName + '.',
      aria: 'Formulari de contacte de ' + siteName,
      toolDesc: 'Contacta amb ' + siteName + '. L’agent pot omplir els camps, però l’usuari confirma l’enviament.'
    }
  };

  var t = STRINGS[langKey()];

  function labelFor(field, form) {
    if (field.id) {
      var explicit = form.querySelector('label[for="' + esc(field.id) + '"]');
      if (explicit) return clean(explicit.textContent);
    }
    var wrapped = field.closest('label');
    if (wrapped) return clean(wrapped.textContent);
    var row = field.closest('.wpforms-field,.wpcf7-form-control-wrap,.frm_form_field,.gfield,.elementor-field-group,.form-field,.field,.form-group,.input-group');
    if (row) {
      var lbl = row.querySelector('.wpforms-field-label,.frm_primary_label,.gfield_label,.elementor-field-label,label');
      if (lbl) return clean(lbl.textContent);
    }
    return clean(field.getAttribute('placeholder') || field.getAttribute('aria-label') || field.name || field.id);
  }

  function formScore(form) {
    var score = 0;
    var text = clean(form.textContent).toLowerCase();
    var fields = form.querySelectorAll('input,textarea,select');
    fields.forEach(function (f) {
      var type = (f.type || '').toLowerCase();
      if (/^(hidden|submit|button|reset|image)$/.test(type) || f.disabled) return;
      score += 1;
      var hay = (labelFor(f, form) + ' ' + (f.name || '') + ' ' + (f.id || '') + ' ' + (f.placeholder || '')).toLowerCase();
      if (/nom|nombre|name|email|e-mail|correo|correu|tel[eèé]fon|telefono|teléfono|phone|missatge|mensaje|message|assumpte|asunto|subject/.test(hay)) score += 3;
    });
    if (/contact|contacte|contacto|contactar|send|enviar|missatge|mensaje|message/.test(text)) score += 5;
    if (/search|buscar|cerca/.test(text) && fields.length <= 2) score -= 8;
    return score;
  }

  function findForm() {
    if (cfg.selector) {
      try {
        var el = document.querySelector(cfg.selector);
        if (el) return el.tagName.toLowerCase() === 'form' ? el : el.querySelector('form');
      } catch (e) {}
    }
    var forms = Array.prototype.slice.call(document.querySelectorAll('form'));
    if (!forms.length) return null;
    forms.sort(function (a, b) { return formScore(b) - formScore(a); });
    return formScore(forms[0]) >= 7 ? forms[0] : null;
  }

  function fieldDescription(field, label) {
    var hay = (clean(label) + ' ' + (field.name || '') + ' ' + (field.id || '') + ' ' + (field.placeholder || '') + ' ' + (field.type || '')).toLowerCase();
    if (/email|e-mail|correo|correu/.test(hay)) return t.email;
    if (/tel[eèé]fon|telefono|teléfono|phone|mobile|m[oòó]bil|movil/.test(hay)) return t.phone;
    if (/nom|nombre|name/.test(hay)) return t.name;
    if (/assumpte|asunto|subject/.test(hay)) return t.subject;
    if (/missatge|mensaje|message|coment/.test(hay)) return t.message;
    if (/privac|legal|consent|accept|acept/.test(hay) || (field.type || '').toLowerCase() === 'checkbox') return t.consent;
    return clean(label) || t.fallback;
  }

  function semanticName(field, label, index) {
    var hay = (clean(label) + ' ' + (field.id || '') + ' ' + (field.placeholder || '') + ' ' + (field.type || '')).toLowerCase();
    if (/email|e-mail|correo|correu/.test(hay)) return 'email';
    if (/tel[eèé]fon|telefono|teléfono|phone|mobile|m[oòó]bil|movil/.test(hay)) return 'phone';
    if (/nom|nombre|name/.test(hay)) return 'name';
    if (/assumpte|asunto|subject/.test(hay)) return 'subject';
    if (/missatge|mensaje|message|coment/.test(hay)) return 'message';
    if (/privac|legal|consent|accept|acept/.test(hay) || (field.type || '').toLowerCase() === 'checkbox') return 'consent';
    return 'field_' + index;
  }

  function enhance() {
    attempts += 1;
    var form = findForm();
    if (!form) return false;
    if (form.dataset.gavWebmcp === '1') return true;

    form.removeAttribute('toolautosubmit');
    form.setAttribute('toolname', cfg.toolName || 'contact_site');
    form.setAttribute('tooldescription', cfg.toolDescription || t.toolDesc);
    if (!form.getAttribute('aria-label') && !form.getAttribute('aria-labelledby')) {
      form.setAttribute('aria-label', cfg.formAriaLabel || t.aria);
    }

    var used = Object.create(null);
    var index = 0;
    form.querySelectorAll('input,textarea,select').forEach(function (field) {
      var type = (field.type || '').toLowerCase();
      if (/^(hidden|submit|button|reset|image)$/.test(type)) return;
      index += 1;
      var label = labelFor(field, form);
      var name = clean(field.name);
      if (!name) {
        var base = semanticName(field, label, index);
        name = base;
        var suffix = 2;
        while (used[name]) name = base + '_' + (suffix++);
        field.name = name;
      }
      used[name] = true;
      if (!field.getAttribute('toolparamdescription')) field.setAttribute('toolparamdescription', fieldDescription(field, label));
      if (!field.getAttribute('aria-label') && !field.getAttribute('aria-labelledby')) field.setAttribute('aria-label', label || name);
    });

    form.dataset.gavWebmcp = '1';
    return true;
  }

  function boot() {
    if (enhance()) return;
    if ('MutationObserver' in window) {
      observer = new MutationObserver(function () {
        if (enhance() && observer) observer.disconnect();
        if (attempts > 20 && observer) observer.disconnect();
      });
      observer.observe(document.documentElement, { childList: true, subtree: true });
      setTimeout(function () { if (observer) observer.disconnect(); }, 6000);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
  else boot();
})();
