/**
 * RANSA - Capa de Front / Presentación / UI (DOM Manipulation, Events & Rendering)
 * 
 * Gestiona la interacción del usuario, el renderizado de vistas,
 * la captura de eventos, los estados visuales (carga/feedback)
 * y la delegación hacia las capas de Lógica y Conexión.
 */

(function (global) {
  'use strict';

  // Referencias a las capas colaboradoras
  const Connection = () => global.RansaConnection;
  const Logic = () => global.RansaLogic;

  const RansaUI = {
    /**
     * Sistema unificado de notificaciones visuales (Toasts o Alerts flotantes)
     */
    notify(type = 'info', message = '', title = '') {
      if (global.toast && typeof global.toast[type] === 'function') {
        global.toast[type](message, title);
        return;
      }

      // Si no existe el sistema de toast de CoolAdmin, renderizamos un banner accesible
      const containerId = 'ransa-alert-container';
      let container = document.getElementById(containerId);
      if (!container) {
        container = document.createElement('div');
        container.id = containerId;
        container.style.position = 'fixed';
        container.style.top = '20px';
        container.style.right = '20px';
        container.style.zIndex = '99999';
        container.style.maxWidth = '360px';
        document.body.appendChild(container);
      }

      const alertEl = document.createElement('div');
      const bsType = type === 'error' ? 'danger' : (type === 'warning' ? 'warning' : (type === 'success' ? 'success' : 'primary'));
      alertEl.className = `alert alert-${bsType} alert-dismissible fade show shadow-sm mb-2`;
      alertEl.role = 'alert';
      alertEl.innerHTML = `
        ${title ? `<strong>${title}</strong><br>` : ''}
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
      `;

      container.appendChild(alertEl);
      setTimeout(() => {
        alertEl.classList.remove('show');
        setTimeout(() => alertEl.remove(), 250);
      }, 4000);
    },

    /**
     * Muestra diálogo de confirmación no bloqueante o estándar
     */
    confirm(message) {
      return window.confirm(message);
    },

    /**
     * Módulo de presentación para Gestión de Roles (roles.php / roles_l.php)
     */
    roles: {
      reset() {
        Connection().loadFragment('roles.php', {}, 'contenedor');
      },

      view(codigo) {
        Connection().loadFragment('roles.php', { cod: codigo }, 'contenedor');
      },

      save(op) {
        const form = document.getElementById('form') || (document.forms ? document.forms['form'] : null);
        const opInput = document.getElementById('op');
        const codigoInput = document.getElementById('codigo');
        const nombreInput = document.getElementById('nombre');

        const codigoVal = codigoInput ? codigoInput.value : '';
        const nombreVal = nombreInput ? nombreInput.value : '';

        // Construir payload a través de la capa de Lógica
        const payload = Logic().buildRolePayload(op, codigoVal, nombreVal);

        // Validar negocio mediante la capa de Lógica
        const validation = Logic().validateRole(payload);
        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (nombreInput && (!nombreVal || nombreVal.trim().length < 2)) {
            nombreInput.focus();
          }
          return;
        }

        // Si es eliminación, solicitar confirmación
        if (op === 'E') {
          const confirmed = RansaUI.confirm('¿Eliminar este rol y sus asignaciones de usuarios y aplicaciones? Esta acción no se puede deshacer.');
          if (!confirmed) return;
        }

        // Asignar al input oculto si existe
        if (opInput) opInput.value = op;

        // Delegar envío y actualización a la capa de Conexión
        Connection().loadFragment('roles_l.php', payload, 'contenedor');
      },

      insert() {
        this.save('I');
      },

      modify() {
        this.save('M');
      },

      remove() {
        this.save('E');
      },

      filterTable(term) {
        RansaUI.filterTableRows('myTable', term, 1);
      }
    },

    /**
     * Módulo de presentación para Asociación Aplicaciones - Roles (roles_aplicaciones.php)
     */
    roleApps: {
      reset() {
        Connection().loadFragment('roles_aplicaciones.php', {}, 'contenedor');
      },

      query() {
        const selectRol = document.getElementById('rol');
        const rolVal = selectRol ? selectRol.value : '';
        if (!rolVal) {
          RansaUI.notify('warning', 'Por favor seleccione un rol.');
          if (selectRol) selectRol.focus();
          return;
        }
        Connection().loadFragment('roles_aplicaciones.php', { rol: rolVal }, 'contenedor');
      },

      toggle(checkboxId, codAplicacion, codRol) {
        const checkbox = document.getElementById(checkboxId);
        const isChecked = checkbox ? checkbox.checked : false;
        const op = isChecked ? 'I' : 'E';

        const payload = Logic().buildRoleAppPayload(op, codRol, codAplicacion);
        const validation = Logic().validateRoleAppAssociation(payload);

        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (checkbox) checkbox.checked = !isChecked; // Revertir visualmente
          return;
        }

        Connection().loadFragment('roles_aplicaciones_l.php', payload, 'contenedor', {
          onSuccess: () => {
            const msg = isChecked ? 'Aplicación asociada al rol.' : 'Aplicación desasociada del rol.';
            RansaUI.notify('info', msg);
          },
          onError: () => {
            if (checkbox) checkbox.checked = !isChecked; // Revertir en error
          }
        });
      },

      filterTable(term) {
        RansaUI.filterTableRows('myTable', term, 1);
      }
    },

    /**
     * Módulo de presentación para Asociación Usuarios - Roles (apli_roles.php)
     */
    userRoles: {
      reset() {
        Connection().loadFragment('apli_roles.php', {}, 'contenedor');
      },

      query() {
        const selectUser = document.getElementById('rol');
        const userVal = selectUser ? selectUser.value : '';
        if (!userVal) {
          RansaUI.notify('warning', 'Por favor seleccione un usuario.');
          if (selectUser) selectUser.focus();
          return;
        }
        Connection().loadFragment('apli_roles.php', { rol: userVal }, 'contenedor');
      },

      toggle(checkboxId, codUsuario, codRol) {
        const checkbox = document.getElementById(checkboxId);
        const isChecked = checkbox ? checkbox.checked : false;
        const op = isChecked ? 'I' : 'E';

        const payload = Logic().buildUserRolePayload(op, codRol, codUsuario);
        const validation = Logic().validateUserRoleAssociation(payload);

        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (checkbox) checkbox.checked = !isChecked;
          return;
        }

        Connection().loadFragment('apli_roles_l.php', payload, 'contenedor', {
          onSuccess: () => {
            const msg = isChecked ? 'Rol asignado al usuario.' : 'Rol desasignado del usuario.';
            RansaUI.notify('info', msg);
          },
          onError: () => {
            if (checkbox) checkbox.checked = !isChecked;
          }
        });
      },

      filterTable(term) {
        RansaUI.filterTableRows('myTable', term, 1);
      }
    },

    /**
     * Módulo de presentación para Cambio de Contraseña (cambio.php / cambio_l.php)
     */
    password: {
      change() {
        const claveActualInput = document.getElementById('clave_actual');
        const claveNuevaInput = document.getElementById('clave_nueva');
        const claveConfirmarInput = document.getElementById('clave_confirmar');

        const clave_actual = claveActualInput ? claveActualInput.value : '';
        const clave_nueva = claveNuevaInput ? claveNuevaInput.value : '';
        const clave_confirmar = claveConfirmarInput ? claveConfirmarInput.value : '';

        // Validar mediante la capa de Lógica
        const validation = Logic().validatePasswordChange({ clave_actual, clave_nueva, clave_confirmar });
        if (!validation.isValid) {
          RansaUI.notify('warning', validation.errors.join(' '));
          if (!clave_actual && claveActualInput) {
            claveActualInput.focus();
          } else if ((!clave_nueva || clave_nueva.length < 4) && claveNuevaInput) {
            claveNuevaInput.focus();
          } else if (claveConfirmarInput) {
            claveConfirmarInput.focus();
          }
          return;
        }

        // Delegar envío a la capa de Conexión
        Connection().loadFragment('cambio_l.php', { clave_actual, clave_nueva }, 'contenedor');
      },

      toggleVisibility(fieldId) {
        const input = document.getElementById(fieldId);
        const icon = document.getElementById('icon_' + fieldId);
        if (!input || !icon) return;

        if (input.type === 'password') {
          input.type = 'text';
          icon.classList.remove('fa-eye');
          icon.classList.add('fa-eye-slash');
        } else {
          input.type = 'password';
          icon.classList.remove('fa-eye-slash');
          icon.classList.add('fa-eye');
        }
      }
    },

    colaboradores: {
      getState() {
        try { return JSON.parse(global.sessionStorage?.getItem('ransa_dot_state') || '{}'); }
        catch (_) { return {}; }
      },
      setState(patch = {}) {
        const next = { ...this.getState(), ...patch };
        try { global.sessionStorage?.setItem('ransa_dot_state', JSON.stringify(next)); } catch (_) {}
        return next;
      },

      bind(container) {
        const scope = container || document;
        const root = scope.querySelector('[data-dot-module], [data-colaboradores-dotacion]');
        if (!root || root.dataset.bound === 'true') return;
        root.dataset.bound = 'true';

        const mod = root.dataset.dotModule || '';
        const q = (s) => root.querySelector(s);
        const mk = (tag, props = {}, text = '') => {
          const el = document.createElement(tag);
          Object.entries(props).forEach(([k, v]) => {
            if (k === 'dataset') Object.assign(el.dataset, v);
            else el[k] = v;
          });
          if (text) el.textContent = text;
          return el;
        };

        const tabs = Array.from(root.querySelectorAll('[data-form-tab]'));
        const panels = Array.from(root.querySelectorAll('[data-form-panel]'));
        const canvas = q('#canvasFirma');
        const ctx = canvas ? canvas.getContext('2d') : null;

        let csrfToken = '';
        let catalogos = { colaboradores: [], tipos_dotacion: [], elementos_dotacion: [], vigencias: [], tallas: [] };
        let activeColab = null;
        let dibujando = false;
        let tieneFirma = false;
        let firmaId = null;

        const openModule = (url) => Connection().loadFragment(url, {}, 'contenedor', { method: 'GET' });

        const setBanner = (type, text, actions = []) => {
          const el = q('#form-message');
          if (!el) return;
          if (!text) { el.className = 'mt-3 no-print'; el.innerHTML = ''; return; }
          el.className = `alert alert-${type} d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 no-print`;
          el.innerHTML = '';
          el.appendChild(mk('span', {}, text));
          if (actions.length) {
            const grp = mk('div', { className: 'd-flex flex-wrap gap-2' });
            actions.forEach(([label, url, btnClass = 'btn-sm btn-primary']) => {
              const b = mk('button', { type: 'button', className: `btn ${btnClass}` }, label);
              b.addEventListener('click', () => openModule(url));
              grp.appendChild(b);
            });
            el.appendChild(grp);
          }
        };

        const msgFirma = (t, c = '#374151') => {
          const el = q('#mensaje');
          if (el) { el.textContent = t; el.style.color = c; }
        };

        const fillSel = (sel, items, emptyLabel, selected = '') => {
          if (!sel) return;
          sel.innerHTML = '';
          if (emptyLabel !== null) sel.appendChild(mk('option', { value: '' }, emptyLabel));
          items.forEach((it) => {
            const val = typeof it === 'object' ? it.value : it;
            const lbl = typeof it === 'object' ? it.label : it;
            sel.appendChild(mk('option', { value: String(val) }, String(lbl)));
          });
          if (selected !== undefined && selected !== null) sel.value = String(selected);
        };

        const fillDl = (id, vals) => {
          const dl = q(`#${id}`);
          if (!dl) return;
          dl.innerHTML = '';
          vals.forEach((v) => dl.appendChild(mk('option', { value: String(v) })));
        };

        // Renderiza resultados filtrados en cualquier picker sin usar <select>
        const renderPickerList = (box, query, onPick, excludeId = 0) => {
          if (!box) return;
          const matches = catalogos.colaboradores
            .filter((c) => Number(c.id) !== Number(excludeId) && (!query || Logic().matchesSearch(`${c.nombre} ${c.cedula}`, query)))
            .slice(0, 20);
          box.innerHTML = '';
          if (!matches.length) {
            box.appendChild(mk('div', { className: 'p-2 text-muted small' }, 'Sin coincidencias.'));
          } else {
            matches.forEach((c) => {
              const btn = mk('button', { type: 'button', className: 'colab-picker__item' });
              btn.append(mk('span', { className: 'fw-semibold' }, c.nombre), mk('span', { className: 'badge bg-light text-dark border' }, c.cedula));
              btn.addEventListener('click', () => { box.hidden = true; onPick(c); });
              box.appendChild(btn);
            });
          }
          box.hidden = false;
        };

        const syncColabPickers = () => {
          const curId = activeColab ? String(activeColab.id) : '';
          fillSel(q('#global-colaborador-select'), catalogos.colaboradores.map((c) => ({ value: c.id, label: `${c.nombre} — ${c.cedula}` })), '-- Nuevo colaborador --', curId);
          fillSel(q('#acta-colaborador-select'), catalogos.colaboradores.map((c) => ({ value: c.id, label: `${c.nombre} — ${c.cedula}` })), '-- Seleccionar colaborador --', curId);
        };

        const setActiveColab = (colab, infoLab = undefined) => {
          activeColab = colab?.id ? { ...colab, id: Number(colab.id) } : null;
          this.setState({ colabId: activeColab ? activeColab.id : null });
          const label = activeColab ? `${activeColab.nombre} · ${activeColab.cedula}` : (mod === 'personal' ? 'Nuevo colaborador' : 'Sin colaborador seleccionado');
          ['#active-colab-badge', '#laboral-colab-info', '#solicitud-colab-info'].forEach((s) => {
            const el = q(s);
            if (el) el.textContent = label;
          });
          if (activeColab) {
            [['#pers-id', activeColab.id], ['#pers-nombre', activeColab.nombre], ['#pers-cedula', activeColab.cedula],
             ['#pers-genero', activeColab.genero], ['#pers-nacimiento', activeColab.nacimiento],
             ['#pers-edad', Logic().calculateAgeFromBirthdate(activeColab.nacimiento || '')],
             ['#global-colaborador-select', activeColab.id], ['#acta-colaborador-select', activeColab.id]].forEach(([s, v]) => {
              const el = q(s);
              if (el) el.value = v || '';
            });
            if (infoLab !== undefined) {
              ['ingreso', 'cargo', 'tipo_contrato', 'agencia', 'estado', 'jefe_inmediato_id', 'gerencia', 'centro_costo', 'nombre_centro_costo', 'tipo_costo', 'empresa', 'plataforma', 'proceso', 'funcion', 'motivo_retiro'].forEach((k) => {
                const el = q(`#form-laboral [name="${k}"]`);
                if (el) el.value = infoLab?.[k] || (k === 'estado' ? 'ACTIVO' : '');
              });
              const jefeSearch = q('#lab-jefe-search');
              if (jefeSearch) {
                const j = catalogos.colaboradores.find((c) => Number(c.id) === Number(infoLab?.jefe_inmediato_id));
                jefeSearch.value = j ? `${j.nombre} (${j.cedula})` : '';
              }
            }
          } else {
            q('#form-personal')?.reset();
            q('#form-laboral')?.reset();
            if (q('#pers-id')) q('#pers-id').value = '';
            if (q('#lab-jefe-id')) q('#lab-jefe-id').value = '';
            if (q('#lab-jefe-search')) q('#lab-jefe-search').value = '';
          }
        };

        const loadColab = async (id) => {
          if (!id) return setActiveColab(null, null);
          try {
            const r = await Connection().getDotacionColaborador({ id });
            setActiveColab(r.colaborador, r.info_laboral);
            if (mod === 'acta' || tabs.find((t) => t.getAttribute('aria-selected') === 'true')?.dataset.formTab === 'panel-acta') {
              await cargarActa(r.colaborador.id);
            }
          } catch (e) { RansaUI.notify('warning', e.message); }
        };

        const renderCatalogo = (filter = '') => {
          const box = q('#sol-catalogo-container');
          if (!box) return;
          const checked = new Set(Array.from(box.querySelectorAll('input:checked')).map((i) => i.value));
          box.innerHTML = '';
          (catalogos.tipos_dotacion || []).forEach((t) => {
            const items = (catalogos.elementos_dotacion || []).filter((e) => Number(e.tipo_dotacion_id) === Number(t.id) && (!filter || Logic().matchesSearch(e.nombre_elemento, filter)));
            if (!items.length) return;
            const fs = mk('fieldset');
            fs.appendChild(mk('legend', { className: 'form-label fw-bold mb-2' }, t.nombre_tipo));
            const grid = mk('div', { className: 'choice-grid' });
            items.forEach((it) => {
              const lbl = mk('label', { className: 'choice-grid__item' });
              const cb = mk('input', { type: 'checkbox', name: 'dotacion_ids[]', value: String(it.id), checked: checked.has(String(it.id)) });
              lbl.append(cb, mk('span', {}, it.nombre_elemento));
              grid.appendChild(lbl);
            });
            fs.appendChild(grid);
            box.appendChild(fs);
          });
        };

        const renderActa = (acta) => {
          if (!acta) return;
          const c = acta.colaborador || {};
          if (q('#acta-nombre')) q('#acta-nombre').textContent = c.nombre || '—';
          if (q('#acta-cedula')) q('#acta-cedula').textContent = c.cedula || '—';
          if (q('#acta-tallas')) q('#acta-tallas').textContent = acta.tallas_resumen || 'Sin especificar';
          if (q('#acta-fecha')) q('#acta-fecha').textContent = acta.fecha_firma || 'Pendiente de firma';
          if (q('#acta-numero-wrap')) q('#acta-numero-wrap').hidden = !acta.numero_entrega;
          if (q('#acta-numero-entrega')) q('#acta-numero-entrega').textContent = acta.numero_entrega || '—';
          [['#acta-ley-list', acta.dotacion_ley], ['#acta-epp-list', acta.dotacion_epp]].forEach(([sel, arr]) => {
            const ul = q(sel);
            if (!ul) return;
            ul.innerHTML = '';
            if (!arr?.length) { ul.appendChild(mk('li', { className: 'text-muted' }, 'Sin elementos aprobados.')); return; }
            arr.forEach((it) => ul.appendChild(mk('li', {}, `${it.nombre_elemento}${it.talla ? ` (Talla: ${it.talla})` : ''}${it.observaciones ? ` — ${it.observaciones}` : ''}`)));
          });
          const fBox = q('#acta-firma-preview');
          if (fBox) {
            fBox.innerHTML = '';
            fBox.appendChild(acta.firma_url ? mk('img', { src: acta.firma_url, alt: 'Firma del colaborador' }) : mk('span', { className: 'text-muted small' }, 'Pendiente de firma electrónica'));
          }
        };

        const cargarActa = async (id) => {
          const cid = Number(id || activeColab?.id || q('#acta-colaborador-select')?.value || 0);
          if (!cid) return renderActa({ colaborador: {}, tallas_resumen: '—', dotacion_ley: [], dotacion_epp: [] });
          try { renderActa((await Connection().getActaDotacion(cid)).acta); }
          catch (e) { RansaUI.notify('warning', e.message); }
        };

        const resolverAprobacion = async (id, est, talla, obs, motivo, colabId) => {
          const v = Logic().validateAprobacionDotacion({ id, estado_dotacion: est, motivo_rechazo: motivo });
          if (!v.isValid) return RansaUI.notify('warning', v.errors.join(' '));
          try {
            const r = await Connection().resolverAprobacionDotacion({ id, estado_dotacion: est, talla_asignada: talla, observaciones: obs, motivo_rechazo: motivo }, csrfToken);
            if (est === 'Aprobado') {
              this.setState({ colabId: Number(colabId) });
              RansaUI.notify('success', 'Dotación aprobada. Redirigiendo a Firma y Acta...');
              if (mod === 'aprobacion') {
                return openModule('dot_acta.html');
              }
              await loadColab(colabId);
              activateTab('panel-acta');
              return;
            }
            RansaUI.notify('info', r.message);
            await cargarAprobaciones();
          } catch (e) { RansaUI.notify('error', e.message); }
        };

        const cargarAprobaciones = async () => {
          const tbody = q('#tbody-aprobaciones');
          if (!tbody) return;
          try {
            const r = await Connection().listAprobacionesDotacion({ q: q('#aprob-search')?.value.trim() || '', estado: q('#aprob-estado-filter')?.value || 'Pendiente' });
            tbody.innerHTML = '';
            const rows = r.asignaciones || [];
            const cnt = { Pendiente: 0, Aprobado: 0, Rechazado: 0 };
            rows.forEach((x) => { if (cnt[x.estado_dotacion] !== undefined) cnt[x.estado_dotacion]++; });
            if (q('#kpi-pendientes')) q('#kpi-pendientes').textContent = `${cnt.Pendiente} Pendientes`;
            if (q('#kpi-aprobadas')) q('#kpi-aprobadas').textContent = `${cnt.Aprobado} Aprobadas`;
            if (q('#kpi-rechazadas')) q('#kpi-rechazadas').textContent = `${cnt.Rechazado} Rechazadas`;

            if (!rows.length) {
              const tr = mk('tr');
              tr.appendChild(mk('td', { colSpan: 9, className: 'text-center text-muted py-4' }, 'No hay solicitudes que coincidan.'));
              tbody.appendChild(tr);
              return;
            }
            rows.forEach((row) => {
              const tr = mk('tr');
              const selTalla = mk('select', { className: 'form-select form-select-sm approval-talla-select' });
              fillSel(selTalla, catalogos.tallas || [], 'Buscar...', row.talla_asignada || '');
              const inObs = mk('input', { type: 'text', className: 'form-control form-control-sm approval-input', placeholder: 'Observaciones', value: row.observaciones || '' });
              const inRec = mk('input', { type: 'text', className: 'form-control form-control-sm approval-input', placeholder: 'Rechazo', value: row.motivo_rechazo || '' });
              const cls = row.estado_dotacion === 'Aprobado' ? 'bg-success-subtle text-success border border-success-subtle' : (row.estado_dotacion === 'Rechazado' ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle');

              const tdTipo = mk('td');
              tdTipo.append(mk('div', { className: 'fw-semibold' }, row.nombre_elemento), mk('small', { className: 'text-muted' }, row.nombre_tipo));
              const tdTalla = mk('td'); tdTalla.appendChild(selTalla);
              const tdEst = mk('td'); tdEst.appendChild(mk('span', { className: `badge ${cls}` }, row.estado_dotacion || 'Pendiente'));
              const tdObs = mk('td'); tdObs.appendChild(inObs);
              const tdRec = mk('td'); tdRec.appendChild(inRec);

              const tdAcc = mk('td', { className: 'text-end' });
              const wrap = mk('div', { className: 'approval-actions' });
              const bRej = mk('button', { type: 'button', className: 'btn btn-danger btn-approval-icon', title: 'Rechazar', innerHTML: '<i class="fa-regular fa-circle-xmark"></i>' });
              bRej.addEventListener('click', () => resolverAprobacion(row.id, 'Rechazado', selTalla.value, inObs.value, inRec.value, row.colaborador_id));
              const bOk = mk('button', { type: 'button', className: 'btn btn-success btn-sm fw-semibold', title: 'Aprobar e ir a firma', innerHTML: '<i class="fa-solid fa-check me-1"></i>Aprobar' });
              bOk.addEventListener('click', () => resolverAprobacion(row.id, 'Aprobado', selTalla.value, inObs.value, inRec.value, row.colaborador_id));
              wrap.append(bRej, bOk);
              tdAcc.appendChild(wrap);
              tr.append(mk('td', { className: 'fw-semibold' }, row.nombre), mk('td', {}, row.cedula), mk('td', {}, row.centro_costo || '—'), tdTipo, tdTalla, tdEst, tdObs, tdRec, tdAcc);
              tbody.appendChild(tr);
            });
          } catch (e) { RansaUI.notify('error', e.message); }
        };

        // Canvas de Firma (base DEMO)
        const pos = (e) => {
          const r = canvas.getBoundingClientRect();
          return { x: (e.clientX - r.left - canvas.clientLeft) * (canvas.width / canvas.clientWidth), y: (e.clientY - r.top - canvas.clientTop) * (canvas.height / canvas.clientHeight) };
        };
        const prepararCanvas = () => {
          if (!canvas || !ctx || !canvas.clientWidth || !canvas.clientHeight) return;
          const s = global.devicePixelRatio || 1;
          const w = Math.round(canvas.clientWidth * s), h = Math.round(canvas.clientHeight * s);
          if ((canvas.width === w && canvas.height === h) || (tieneFirma && canvas.width > 0)) return;
          canvas.width = w; canvas.height = h;
          ctx.lineWidth = 2.5 * s; ctx.lineCap = 'round'; ctx.strokeStyle = '#111827';
        };
        const cargarFirmas = async () => {
          const lista = q('#listaFirmas');
          if (!lista) return;
          try {
            const d = await Connection().listFirmas();
            lista.innerHTML = d.firmas.length ? '' : '<p>No hay firmas guardadas.</p>';
            d.firmas.forEach((f) => {
              const art = mk('article', { className: 'firma-guardada' });
              const p = mk('p');
              p.append(mk('strong', {}, `Firma #${f.id}`), mk('br'), document.createTextNode(`${f.tipo_mime} · ${f.creado_en}`));
              art.append(p, mk('button', { type: 'button', className: 'firma-btn', textContent: 'Usar / Verificar', dataset: { id: String(f.id) } }));
              lista.appendChild(art);
            });
          } catch (e) { lista.textContent = e.message; }
        };
        const guardarCanvas = async () => {
          if (!tieneFirma) throw new Error('Primero dibuja una firma.');
          const d = await Connection().saveFirma(canvas.toDataURL('image/png'));
          firmaId = d.id;
          if (q('#idFirmaGuardada')) q('#idFirmaGuardada').value = String(d.id);
          if (q('#imagenFirmaGuardada')) q('#imagenFirmaGuardada').src = Connection().getFirmaUrl(d.id);
          if (q('#firmaFormulario')) q('#firmaFormulario').hidden = false;
          msgFirma(d.mensaje, '#16a34a');
          await cargarFirmas();
          return d.id;
        };

        if (canvas && ctx) {
          canvas.onpointerdown = (e) => { e.preventDefault(); prepararCanvas(); dibujando = true; tieneFirma = true; firmaId = null; canvas.setPointerCapture(e.pointerId); const p = pos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
          canvas.onpointermove = (e) => { if (!dibujando) return; const p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); };
          canvas.onpointerup = canvas.onpointercancel = () => { if (dibujando) { dibujando = false; ctx.closePath(); } };
        }

        q('#guardar')?.addEventListener('click', async () => { try { await guardarCanvas(); } catch (e) { msgFirma(e.message, '#dc2626'); } });
        q('#limpiar')?.addEventListener('click', () => { ctx?.clearRect(0, 0, canvas.width, canvas.height); tieneFirma = false; firmaId = null; if (q('#firmaFormulario')) q('#firmaFormulario').hidden = true; msgFirma(''); });
        q('#descargar')?.addEventListener('click', () => { if (!firmaId) return msgFirma('Guarda la firma primero.', '#dc2626'); mk('a', { href: Connection().getFirmaUrl(firmaId), download: `firma-${firmaId}.png` }).click(); });
        q('#actualizarFirmas')?.addEventListener('click', cargarFirmas);
        q('#listaFirmas')?.addEventListener('click', (e) => {
          const btn = e.target.closest('[data-id]');
          if (!btn) return;
          firmaId = Number(btn.dataset.id);
          if (q('#idFirmaGuardada')) q('#idFirmaGuardada').value = String(firmaId);
          if (q('#imagenFirmaGuardada')) q('#imagenFirmaGuardada').src = Connection().getFirmaUrl(firmaId);
          if (q('#firmaFormulario')) q('#firmaFormulario').hidden = false;
          const ver = q('#verificacionFirma');
          if (ver) { ver.hidden = false; ver.innerHTML = ''; ver.append(mk('strong', {}, `Firma #${firmaId}`), mk('br'), mk('img', { src: Connection().getFirmaUrl(firmaId), alt: 'Firma' })); }
          msgFirma(`Firma #${firmaId} seleccionada.`, '#16a34a');
        });
        q('#btn-firmar-acta')?.addEventListener('click', async () => {
          const cid = Number(activeColab?.id || q('#acta-colaborador-select')?.value || 0);
          if (!cid) return RansaUI.notify('warning', 'Selecciona un colaborador.');
          try {
            const fid = firmaId || Number(q('#idFirmaGuardada')?.value || 0) || await guardarCanvas();
            const r = await Connection().firmarActaDotacion({ colaborador_id: cid, firma_id: fid }, csrfToken);
            renderActa(r.acta);
            RansaUI.notify('success', r.message);
            setBanner('success', r.message);
          } catch (e) { msgFirma(e.message, '#dc2626'); RansaUI.notify('warning', e.message); }
        });

        const activateTab = (id) => {
          tabs.forEach((t) => { const s = t.dataset.formTab === id; t.setAttribute('aria-selected', String(s)); t.tabIndex = s ? 0 : -1; });
          panels.forEach((p) => { p.hidden = p.id !== id; });
          if (id === 'panel-aprobacion') cargarAprobaciones();
          if (id === 'panel-acta') { prepararCanvas(); cargarActa(); }
        };
        if (tabs.length) activateTab('panel-personal');

        // Buscador de colaboradores (sin lista desplegable)
        const picker = q('[data-colab-picker]');
        const pickerInput = picker?.querySelector('[data-picker-input]');
        const pickerResults = picker?.querySelector('[data-picker-results]');
        pickerInput?.addEventListener('input', () => renderPickerList(pickerResults, pickerInput.value.trim(), (c) => { pickerInput.value = `${c.nombre} — ${c.cedula}`; loadColab(c.id); }));
        pickerInput?.addEventListener('focus', () => { if (catalogos.colaboradores.length) renderPickerList(pickerResults, pickerInput.value.trim(), (c) => { pickerInput.value = `${c.nombre} — ${c.cedula}`; loadColab(c.id); }); });
        picker?.querySelector('[data-picker-clear]')?.addEventListener('click', () => { if (pickerInput) pickerInput.value = ''; if (pickerResults) pickerResults.hidden = true; setActiveColab(null, null); setBanner('', ''); });

        // Buscador Jefe Inmediato (sin lista desplegable)
        const jefeInput = q('#lab-jefe-search');
        const jefeResults = q('#lab-jefe-results');
        jefeInput?.addEventListener('input', () => {
          if (!jefeInput.value.trim() && q('#lab-jefe-id')) q('#lab-jefe-id').value = '';
          renderPickerList(jefeResults, jefeInput.value.trim(), (c) => {
            if (q('#lab-jefe-id')) q('#lab-jefe-id').value = String(c.id);
            jefeInput.value = `${c.nombre} (${c.cedula})`;
          }, activeColab?.id || 0);
        });
        jefeInput?.addEventListener('focus', () => {
          if (catalogos.colaboradores.length) renderPickerList(jefeResults, jefeInput.value.trim(), (c) => {
            if (q('#lab-jefe-id')) q('#lab-jefe-id').value = String(c.id);
            jefeInput.value = `${c.nombre} (${c.cedula})`;
          }, activeColab?.id || 0);
        });

        root.addEventListener('click', (e) => {
          const t = e.target.closest('[data-form-tab], [data-go-tab]');
          if (t) activateTab(t.dataset.formTab || t.dataset.goTab);
          if (picker && !picker.contains(e.target) && pickerResults) pickerResults.hidden = true;
          if (jefeInput && !jefeInput.parentElement.contains(e.target) && jefeResults) jefeResults.hidden = true;
        });

        q('#btn-imprimir-acta')?.addEventListener('click', () => global.print());
        q('#btn-volver-aprobacion')?.addEventListener('click', () => openModule('dot_aprobacion.html'));
        q('#acta-colaborador-select')?.addEventListener('change', (e) => cargarActa(e.target.value));
        q('#btn-cargar-acta')?.addEventListener('click', () => cargarActa());
        q('#pers-nacimiento')?.addEventListener('change', (e) => { if (q('#pers-edad')) q('#pers-edad').value = Logic().calculateAgeFromBirthdate(e.target.value); });
        q('#btn-limpiar-personal')?.addEventListener('click', () => { setActiveColab(null, null); setBanner('', ''); });
        q('#btn-nuevo-colaborador')?.addEventListener('click', () => { setActiveColab(null, null); setBanner('', ''); activateTab('panel-personal'); q('#pers-nombre')?.focus(); });

        q('#form-personal')?.addEventListener('submit', async (e) => {
          e.preventDefault();
          const p = Object.fromEntries(new FormData(e.currentTarget).entries());
          const v = Logic().validatePersonalDotacion(p);
          if (!v.isValid) return RansaUI.notify('warning', v.errors.join(' '));
          try {
            const r = await Connection().savePersonalDotacion(p, csrfToken);
            const idx = catalogos.colaboradores.findIndex((c) => Number(c.id) === Number(r.colaborador.id));
            if (idx >= 0) catalogos.colaboradores[idx] = r.colaborador; else catalogos.colaboradores.unshift(r.colaborador);
            syncColabPickers();
            setActiveColab(r.colaborador);
            RansaUI.notify('success', `${r.message} Recuerda asignar su información laboral y entregar su dotación.`);
            setBanner('success', `${r.message} Notificación: continúa para asignar información laboral o entregar dotación.`, [
              ['Ir a Info. Laboral →', 'dot_laboral.html', 'btn-sm btn-outline-primary'],
              ['Entregar Dotación →', 'dot_solicitud.html', 'btn-sm btn-primary']
            ]);
            if (tabs.length) activateTab('panel-laboral');
          } catch (err) { setBanner('danger', err.message); }
        });

        q('#form-laboral')?.addEventListener('submit', async (e) => {
          e.preventDefault();
          const p = { ...Object.fromEntries(new FormData(e.currentTarget).entries()), colaborador_id: activeColab?.id || 0 };
          const v = Logic().validateInfoLaboral(p);
          if (!v.isValid) { if (tabs.length) activateTab('panel-personal'); return RansaUI.notify('warning', v.errors.join(' ')); }
          try {
            const r = await Connection().saveLaboralDotacion(p, csrfToken);
            RansaUI.notify('success', `${r.message} Ya puedes registrar la dotación que necesita.`);
            setBanner('success', `${r.message} Continúa con la solicitud de dotación:`, [['Ir a Necesidad de Dotación →', 'dot_solicitud.html']]);
            if (tabs.length) activateTab('panel-solicitud');
          } catch (err) { setBanner('danger', err.message); }
        });

        q('#sol-filtro-elemento')?.addEventListener('input', (e) => renderCatalogo(e.target.value));
        q('#form-solicitud')?.addEventListener('submit', async (e) => {
          e.preventDefault();
          const boxes = Array.from(e.currentTarget.querySelectorAll('input[name="dotacion_ids[]"]:checked'));
          const talla = q('#sol-talla-default')?.value || '';
          const obs = q('#sol-observaciones')?.value.trim() || '';
          const p = { colaborador_id: activeColab?.id || 0, vigencia_id: Number(q('#sol-vigencia')?.value || 0), observaciones: obs, items: boxes.map((b) => ({ dotacion_id: Number(b.value), talla_asignada: talla, observaciones: obs })) };
          const v = Logic().validateSolicitudDotacion(p);
          if (!v.isValid) return RansaUI.notify('warning', v.errors.join(' '));
          try {
            const r = await Connection().saveSolicitudDotacion(p, csrfToken);
            boxes.forEach((b) => { b.checked = false; });
            if (q('#sol-observaciones')) q('#sol-observaciones').value = '';
            if (activeColab) this.setState({ aprobQuery: activeColab.cedula });
            RansaUI.notify('success', `${r.message} Notificado para aprobación de dotación.`);
            setBanner('success', `${r.message} Notificación: solicitud lista para aprobación y entrega.`, [['Ir a Aprobar Dotación →', 'dot_aprobacion.html']]);
            if (tabs.length) {
              if (q('#aprob-search') && activeColab) q('#aprob-search').value = activeColab.cedula;
              if (q('#aprob-estado-filter')) q('#aprob-estado-filter').value = 'Pendiente';
              activateTab('panel-aprobacion');
            }
          } catch (err) { setBanner('danger', err.message); }
        });

        let timer = null;
        q('#aprob-search')?.addEventListener('input', () => { global.clearTimeout(timer); timer = global.setTimeout(cargarAprobaciones, 220); });
        q('#aprob-estado-filter')?.addEventListener('change', cargarAprobaciones);
        q('#btn-refresh-aprobaciones')?.addEventListener('click', cargarAprobaciones);

        Connection().getDotacionBootstrap().then(async (r) => {
          csrfToken = r.csrf_token || '';
          catalogos = r.catalogos || catalogos;
          fillSel(q('#pers-genero'), catalogos.generos || ['FEMENINO', 'MASCULINO'], 'Seleccionar...');
          fillSel(q('#lab-tipo-contrato'), catalogos.tipos_contrato || [], 'Buscar elementos...');
          fillSel(q('#lab-agencia'), catalogos.agencias || [], 'Buscar elementos...');
          fillSel(q('#lab-estado'), catalogos.estados || ['ACTIVO', 'RETIRADO'], null, 'ACTIVO');
          fillSel(q('#lab-empresa'), catalogos.empresas || [], 'Seleccionar...');
          fillSel(q('#lab-plataforma'), catalogos.plataformas || [], 'Seleccionar...');
          [['dl-cargos', 'cargos'], ['dl-gerencias', 'gerencias'], ['dl-centros-costo', 'centros_costo'], ['dl-nombres-centro-costo', 'nombres_centro_costo'], ['dl-tipos-costo', 'tipos_costo'], ['dl-procesos', 'procesos']].forEach(([id, k]) => fillDl(id, catalogos[k] || []));
          fillSel(q('#sol-vigencia'), (catalogos.vigencias || []).map((v) => ({ value: v.id, label: `${v.periodo} (${v.estado_vigencia})` })), null);
          fillSel(q('#sol-talla-default'), catalogos.tallas || [], 'Definir en aprobación...');
          syncColabPickers();
          renderCatalogo();

          const st = this.getState();
          if (st.colabId && mod !== 'aprobacion') {
            await loadColab(st.colabId);
          }
          if (mod === 'aprobacion') {
            if (st.aprobQuery && q('#aprob-search')) {
              q('#aprob-search').value = st.aprobQuery;
              this.setState({ aprobQuery: '' });
            }
            await cargarAprobaciones();
          }
          if (mod === 'acta') {
            prepararCanvas();
            await cargarActa();
          }
        }).catch((e) => setBanner('danger', e.message));

        if (mod === 'acta' || tabs.length) cargarFirmas();
      }
    },

    /**
     * Algoritmo de filtrado de filas de tabla en vivo
     */
    filterTableRows(tableId, term, columnIndex = 1) {
      const table = document.getElementById(tableId);
      if (!table) return;

      const rows = table.getElementsByTagName('tr');
      // Empezar en 1 para saltar fila header
      for (let i = 1; i < rows.length; i++) {
        // Si es fila de footer (colspan), no ocultarla
        if (rows[i].querySelector('th[colspan]')) continue;

        const cell = rows[i].getElementsByTagName('td')[columnIndex];
        if (cell) {
          const text = cell.textContent || cell.innerText || '';
          const match = Logic().matchesSearch(text, term);
          rows[i].style.display = match ? '' : 'none';
        }
      }
    },

    /**
     * Vinculación automática de eventos del DOM en vistas cargadas dinámicamente
     */
    bindLoadedView(container) {
      const target = container || document;

      // 1. Vincular filtro de búsqueda de tablas
      const searchInput = target.querySelector('#myInput');
      if (searchInput && !searchInput.dataset.bound) {
        searchInput.dataset.bound = 'true';
        searchInput.addEventListener('input', (e) => {
          this.filterTableRows('myTable', e.target.value, 1);
        });
      }

      // 2. Prevenir submit recargador en formularios estándar
      const forms = target.querySelectorAll('form[onsubmit="return false;"]');
      forms.forEach((f) => {
        if (!f.dataset.bound) {
          f.dataset.bound = 'true';
          f.addEventListener('submit', (e) => e.preventDefault());
        }
      });

      // 3. Vincular módulo de colaboradores, dotación y firma
      this.colaboradores.bind(target);
    },

    /**
     * Inicialización global de la capa de UI
     */
    init() {
      // Escuchar eventos de carga de fragmentos dinámicos en el contenedor
      document.addEventListener('ransa:fragment-loaded', (e) => {
        this.bindLoadedView(e.detail && e.detail.container);
      });

      // Delegación de eventos para enlaces de navegación del sidebar
      document.addEventListener('click', (e) => {
        const link = e.target.closest('[data-app-url], .js-app-link');
        if (link) {
          e.preventDefault();
          const url = link.getAttribute('data-app-url') || link.getAttribute('href');
          if (url && url !== '#' && !url.startsWith('javascript:')) {
            Connection().loadFragment(url, {}, 'contenedor');
          }
        }
      });

      // Vinculación inicial de la vista actual
      if (document.readyState !== 'loading') {
        this.bindLoadedView(document);
      } else {
        document.addEventListener('DOMContentLoaded', () => this.bindLoadedView(document));
      }
    }
  };

  // Exponer globalmente
  global.RansaUI = RansaUI;

  // Auto-iniciar la capa de UI
  RansaUI.init();

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = RansaUI;
  }
})(typeof window !== 'undefined' ? window : globalThis);
