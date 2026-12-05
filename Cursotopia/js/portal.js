const PORTAL_API = '/Cursotopia/api.php';

function portalRequest(action, options = {}) {
  const url = new URL(PORTAL_API, window.location.origin);
  url.searchParams.set('action', action);
  Object.entries(options.query || {}).forEach(([key, value]) => {
    if (value !== null && value !== undefined && value !== '') {
      url.searchParams.set(key, value);
    }
  });

  const request = {
    method: options.method || 'GET',
    credentials: 'same-origin',
    headers: {}
  };
  if (options.body !== undefined) {
    request.headers['Content-Type'] = 'application/json';
    request.body = JSON.stringify(options.body);
  }

  return fetch(url, request).then(async response => {
    const text = await response.text();
    let data;
    try {
      data = text ? JSON.parse(text) : {};
    } catch (error) {
      throw new Error('El servidor devolvió una respuesta inválida.');
    }
    if (!response.ok) {
      throw new Error(data.error || data.mensaje || 'No se pudo completar la solicitud.');
    }
    return data;
  });
}

function portalEscape(value) {
  return String(value === null || value === undefined ? '' : value)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function portalCurrentUser() {
  try {
    const storedUser = window.localStorage.getItem('usuario_sesion');
    const user = storedUser ? JSON.parse(storedUser) : null;
    return user && typeof user === 'object' ? user : null;
  } catch (error) {
    return null;
  }
}

function portalUrl(value) {
  const url = String(value || '').trim();
  if (/^https?:\/\//i.test(url) || url.startsWith('/') || url.startsWith('./')) {
    return portalEscape(url);
  }
  return '';
}

function portalAvatar(value) {
  const url = String(value || '').trim();
  if (portalUrl(url)) return portalUrl(url);
  if (/^[A-Za-z0-9._/-]+$/.test(url) && url.indexOf('..') === -1) {
    return portalEscape(`/Cursotopia/${url.replace(/^\/+/, '')}`);
  }
  return '/Cursotopia/img/logo.png';
}

function portalMoney(value) {
  return new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  }).format(Number(value) || 0);
}

function portalPaymentMethod(value) {
  const labels = {
    stripe: 'Tarjeta (Stripe)',
    transferencia: 'Transferencia bancaria',
    gratis: 'Gratis'
  };
  return labels[value] || value || 'Sin pago confirmado';
}

function portalDate(value) {
  if (!value) return '—';
  const date = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) return '—';
  const months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
  return `${String(date.getDate()).padStart(2, '0')} ${months[date.getMonth()]} ${date.getFullYear()}`;
}

function portalDateTime(value) {
  if (!value) return '—';
  const date = new Date(String(value).replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) return '—';
  const time = `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
  return `${portalDate(value)} ${time}`;
}

function portalShowError(id, error) {
  const element = document.getElementById(id);
  if (element) {
    element.textContent = error.message || String(error);
    element.style.color = 'var(--danger)';
  }
}

function portalShowMessage(id, message) {
  const element = document.getElementById(id);
  if (element) {
    element.textContent = message;
    element.style.color = 'var(--primary)';
  }
}

function portalLoadCategories(selectId, includeInactive, includeAllOption = true) {
  const action = includeInactive ? 'categorias-admin' : 'categorias';
  return portalRequest(action).then(categories => {
    const select = document.getElementById(selectId);
    if (select) {
      select.innerHTML = (includeAllOption ? '<option value="">Todas las categorías</option>' : '') +
        categories.map(category => `<option value="${category.id}">${portalEscape(category.nombre)}</option>`).join('');
    }
    return categories;
  });
}

function portalLoadReportCategories(selectId) {
  return portalRequest('categorias-historial').then(categories => {
    const select = document.getElementById(selectId);
    if (select) {
      select.innerHTML = '<option value="">Todas las categorías</option>' +
        categories.map(category => `<option value="${category.id}">${portalEscape(category.nombre)}${Number(category.activo) ? '' : ' (inactiva)'}</option>`).join('');
    }
    return categories;
  });
}

function portalCoursePrice(course) {
  if (course.modalidad_precio === 'curso') return portalMoney(course.costo);
  const prices = (course.niveles || []).filter(level => Number(level.activo) === 1).map(level => Number(level.costo));
  if (!prices.length && course.precio_minimo_nivel !== null && course.precio_minimo_nivel !== undefined) {
    prices.push(Number(course.precio_minimo_nivel));
  }
  return prices.length ? `Desde ${portalMoney(Math.min(...prices))} por nivel` : 'Precio por nivel';
}

function portalCourseCard(course) {
  const image = portalUrl(course.imagen) || '/Cursotopia/img/logo.png';
  const rating = course.calificacion_promedio === null || course.calificacion_promedio === undefined
    ? 'Sin reseñas'
    : `${Number(course.calificacion_promedio).toFixed(2)} / 5 · ${Number(course.cantidad_comentarios)} reseñas`;
  return `<article class="course-card">
    <div class="course-thumb-wrap"><img src="${image}" alt="${portalEscape(course.titulo)}" class="course-img"></div>
    <div class="course-body">
      <h3 class="course-title">${portalEscape(course.titulo)}</h3>
      <div class="instructor">${portalEscape(course.instructor)} · ${portalEscape(course.categoria)}</div>
      <div class="price-row"><span class="price">${portalEscape(portalCoursePrice(course))}</span></div>
      <div class="rating">${portalEscape(rating)}</div>
      <div class="card-meta-row"><span>${Number(course.cantidad_niveles || (course.niveles || []).length)} niveles</span>
        <span>${portalDate(course.fecha_publicacion)}</span></div>
      <div class="card-footer"><a class="btn btn-primary btn-sm full" href="curso.html?id=${encodeURIComponent(course.id)}">Ver curso</a></div>
    </div>
  </article>`;
}

function portalRenderCatalog() {
  const container = document.getElementById('catalogo-cursos');
  if (!container) return;
  const search = document.getElementById('buscar-titulo');
  const navSearch = document.getElementById('buscar-cursos');
  const instructor = document.getElementById('filtro-instructor');
  const category = document.getElementById('filtro-categoria');
  const start = document.getElementById('fecha-desde');
  const end = document.getElementById('fecha-hasta');
  const status = document.getElementById('catalogo-mensaje');
  const searchButton = document.querySelector('.nav-search button');

  const load = () => {
    const query = {
      q: search ? search.value.trim() : '',
      instructor: instructor ? instructor.value.trim() : '',
      categoria_id: category ? category.value : '',
      desde: start ? start.value : '',
      hasta: end ? end.value : ''
    };
    portalRequest('cursos', { query }).then(courses => {
      if (!courses.length) {
        container.innerHTML = '<p>No hay cursos activos que coincidan con la búsqueda.</p>';
        return;
      }
      container.innerHTML = courses.map(portalCourseCard).join('');
    }).catch(error => {
      container.innerHTML = '';
      if (status) status.textContent = error.message;
    });
  };

  if (navSearch) navSearch.addEventListener('input', () => {
    if (search) search.value = navSearch.value;
    load();
  });
  [search, instructor, category, start, end].forEach(element => {
    if (element) element.addEventListener(element === search ? 'input' : 'change', load);
  });
  if (searchButton) searchButton.addEventListener('click', load);
  portalRequest('categorias').then(categories => {
    const pills = document.getElementById('categorias-destacadas');
    if (pills) {
      pills.innerHTML = categories.map(item =>
        `<button type="button" class="category-pill" data-category-id="${portalEscape(item.id)}">${portalEscape(item.nombre)}</button>`
      ).join('');
      pills.querySelectorAll('.category-pill').forEach(button => button.addEventListener('click', () => {
        if (category) category.value = button.dataset.categoryId;
        pills.querySelectorAll('.category-pill').forEach(pill => pill.classList.toggle('active', pill === button));
        load();
      }));
    }
    if (category) {
      category.innerHTML = '<option value="">Todas las categorías</option>' +
        categories.map(item => `<option value="${portalEscape(item.id)}">${portalEscape(item.nombre)}</option>`).join('');
    }
    load();
  }).catch(error => {
    if (status) status.textContent = error.message;
  });
  [
    ['mejor_calificados', 'cursos-mejor-calificados'],
    ['mas_vendidos', 'cursos-mas-vendidos'],
    ['recientes', 'cursos-mas-recientes']
  ].forEach(([order, targetId]) => {
    portalRequest('cursos', { query: { orden: order } }).then(courses => {
      const target = document.getElementById(targetId);
      if (target) target.innerHTML = courses.length ? courses.slice(0, 3).map(portalCourseCard).join('') : '<p>Aún no hay cursos disponibles.</p>';
    }).catch(error => {
      const target = document.getElementById(targetId);
      if (target) target.textContent = error.message;
    });
  });
}

function portalRenderCourseDetail() {
  const container = document.getElementById('detalle-curso');
  if (!container) return;
  const params = new URLSearchParams(window.location.search);
  const courseId = params.get('id');
  if (!courseId) {
    portalShowError('curso-mensaje', new Error('Falta el identificador del curso.'));
    return;
  }

  const currentUser = portalCurrentUser();
  let load;
  if (!currentUser) {
    load = portalRequest('cursos', { query: { id: courseId } })
      .then(course => ({ course, enrolled: false, visitor: true }));
  } else if (currentUser.role === 'student') {
    load = portalRequest('mi-curso', { query: { id: courseId } })
      .then(course => ({ course, enrolled: true, visitor: false }))
      .catch(error => {
        if (error.message.indexOf('No existe una inscripción') !== -1) {
          return portalRequest('curso-compra', { query: { id: courseId } })
            .then(course => ({ course, enrolled: false, visitor: false }));
        }
        throw error;
      });
  } else {
    load = portalRequest('cursos', { query: { id: courseId } })
      .then(course => ({ course, enrolled: false, visitor: true }));
  }

  load.then(({ course, enrolled, visitor }) => {
    const image = portalUrl(course.imagen) || '/Cursotopia/img/logo.png';
    const levels = course.niveles || [];
    if (visitor) {
      container.innerHTML = `<section class="course-card">
        <div class="course-thumb-wrap"><img class="course-img" src="${image}" alt="${portalEscape(course.titulo)}"></div>
        <div class="course-body">
          <h1 class="page-title">${portalEscape(course.titulo)}</h1>
          <p>${portalEscape(course.descripcion)}</p>
          <p class="instructor">${portalEscape(course.instructor)} · ${portalEscape(course.categoria)}</p>
          <p>Para consultar los niveles y acceder al contenido, inicia sesión o crea una cuenta de estudiante. Después podrás inscribirte o comprar el curso.</p>
          <a class="btn btn-primary" href="login.html">Iniciar sesión</a>
          <a class="btn btn-outline" href="registro.html">Registrarme</a>
        </div>
      </section>`;
      portalLoadCourseComments(course.id, false);
      return;
    }
    const ownCourse = currentUser && Number(currentUser.id) === Number(course.instructor_id);
    const canPurchase = !enrolled && !ownCourse && currentUser && currentUser.role === 'student';
    const purchaseNotice = ownCourse
      ? '<p role="status">No puedes comprar ni inscribirte en tu propio curso.</p>'
      : (!currentUser
        ? '<p>Inicia sesión como estudiante para comprar. <a href="login.html">Iniciar sesión</a></p>'
        : (currentUser.role !== 'student'
          ? '<p>Solo los estudiantes pueden comprar o inscribirse a cursos.</p>'
          : ''));
    container.innerHTML = `<section class="course-card">
      <div class="course-thumb-wrap"><img class="course-img" src="${image}" alt="${portalEscape(course.titulo)}"></div>
      <div class="course-body">
        <h1 class="page-title">${portalEscape(course.titulo)}</h1>
        <p>${portalEscape(course.descripcion)}</p>
        <p class="instructor">${portalEscape(course.instructor)} · ${portalEscape(course.categoria)}</p>
        <p class="price">${portalEscape(portalCoursePrice(course))}</p>
        <div id="compra-curso">
          ${enrolled ? `<p>Estás inscrito. El contenido disponible aparecerá abajo.</p>
            <a class="btn btn-outline btn-sm" href="mensajes.html?curso_id=${encodeURIComponent(course.id)}&usuario_id=${encodeURIComponent(course.instructor_id)}">Contactar al instructor</a>` : purchaseNotice}
        </div>
      </div>
    </section>
    <h2 class="section-head">Niveles</h2>
    <div class="grid">${levels.map(level => {
      const unlocked = enrolled && Number(level.accesible) === 1;
      const levelPrice = course.modalidad_precio === 'nivel' ? portalMoney(level.costo) : '';
      return `<article class="course-card course-body">
        <h3>${Number(level.numero_orden)}. ${portalEscape(level.titulo)}</h3>
        <p>${portalEscape(level.descripcion || '')}</p>
        ${levelPrice ? `<p class="price">${portalEscape(levelPrice)}</p>` : ''}
        ${enrolled
          ? (unlocked
            ? `<a class="btn btn-primary btn-sm" href="nivel.html?curso_id=${encodeURIComponent(course.id)}&nivel_id=${encodeURIComponent(level.id)}">Abrir nivel</a>`
            : '<span class="badge purple">Pago pendiente o nivel no comprado</span>')
          : (canPurchase && course.modalidad_precio === 'nivel'
            ? `<button class="btn btn-primary btn-sm comprar-nivel" data-level-id="${portalEscape(level.id)}">Comprar nivel</button>`
            : (canPurchase ? '<span>Disponible después de inscribirte al curso</span>' : ''))}
      </article>`;
    }).join('')}</div>
    ${canPurchase && course.modalidad_precio === 'curso'
      ? `<div class="course-card course-body">
          ${Number(course.costo) > 0
            ? `<label for="forma-pago">Forma de pago</label>
              <select id="forma-pago"><option value="stripe">Tarjeta (Stripe)</option><option value="transferencia">Transferencia bancaria</option></select>
              <p>Ingresa los datos de tu tarjeta en el formulario seguro de Stripe.</p>
              <div id="stripe-card" style="margin:12px 0;"></div>`
            : '<p>Este curso es gratuito.</p>'}
          <button id="comprar-curso-btn" class="btn btn-primary">${Number(course.costo) > 0 ? 'Continuar con la compra' : 'Inscribirme gratis'}</button>
          <p id="compra-mensaje" role="status"></p>
        </div>` : ''}
    ${canPurchase && course.modalidad_precio === 'nivel'
      ? `<div class="course-card course-body">
          ${levels.some(level => Number(level.costo) > 0)
            ? `<label for="forma-pago">Forma de pago</label>
              <select id="forma-pago"><option value="stripe">Tarjeta (Stripe)</option><option value="transferencia">Transferencia bancaria</option></select>
              <p>Ingresa los datos de tu tarjeta en el formulario seguro de Stripe.</p>
              <div id="stripe-card" style="margin:12px 0;"></div>`
            : '<p>Todos los niveles son gratuitos.</p>'}
          <p id="compra-mensaje" role="status"></p>
        </div>` : ''}
    ${enrolled ? '<p id="compra-mensaje" role="status"></p>' : ''}`;

    if (canPurchase) {
      if (course.modalidad_precio === 'curso') {
        document.getElementById('comprar-curso-btn').addEventListener('click', () => {
          portalComprar(course, null);
        });
      } else {
        document.querySelectorAll('.comprar-nivel').forEach(button => {
          button.addEventListener('click', () => portalComprar(course, Number(button.dataset.levelId)));
        });
      }
      const paymentSelect = document.getElementById('forma-pago');
      if (paymentSelect) {
        const paymentButtons = Array.from(container.querySelectorAll('#comprar-curso-btn, .comprar-nivel'));
        const stripeCardContainer = document.getElementById('stripe-card');
        const updatePaymentForm = () => {
          const stripeSelected = paymentSelect.value === 'stripe';
          paymentButtons.forEach(button => {
            button.disabled = stripeSelected;
          });
          if (stripeCardContainer) stripeCardContainer.hidden = !stripeSelected;
          if (!stripeSelected) {
            portalShowMessage('compra-mensaje', 'La transferencia quedará pendiente hasta que administración la valide.');
            return;
          }

          portalShowMessage('compra-mensaje', 'Cargando el formulario seguro de Stripe...');
          portalGetStripeCard().then(() => {
            if (paymentSelect.value !== 'stripe') return;
            paymentButtons.forEach(button => {
              button.disabled = false;
            });
            portalShowMessage('compra-mensaje', 'Ingresa los datos de tu tarjeta para continuar.');
          }).catch(error => {
            if (paymentSelect.value === 'stripe') portalShowError('compra-mensaje', error);
          });
        };
        paymentSelect.addEventListener('change', updatePaymentForm);
        updatePaymentForm();
      }
    }
    if (enrolled || canPurchase) portalAttachStripeRecovery(courseId);
    portalLoadCourseComments(
      course.id,
      enrolled,
      course.estado_inscripcion === 'completada'
    );
  }).catch(error => portalShowError('curso-mensaje', error));
}

function portalLoadCourseComments(courseId, enrolled, completed = false, successMessage = '') {
  const container = document.getElementById('curso-resenas');
  if (!container) return;
  portalRequest('comentarios', { query: { curso_id: courseId } }).then(data => {
    const average = data.promedio === null ? 'Sin calificaciones' : `${Number(data.promedio).toFixed(2)} / 5`;
    const comments = data.comentarios.length ? data.comentarios.map(comment => {
      const avatar = portalAvatar(comment.avatar);
      const rating = comment.calificacion
        ? `<span class="rating" aria-label="${Number(comment.calificacion)} de 5 estrellas">${'★'.repeat(Number(comment.calificacion))}</span>`
        : '';
      return `<article class="message-item">
        <img class="message-avatar" src="${avatar}" alt="">
        <div class="message-bubble">
          <strong>${portalEscape(comment.estudiante)}</strong> ${rating}
          <p>${portalEscape(comment.comentario)}</p>
          <small class="message-meta">${portalDate(comment.fecha_creacion)}</small>
        </div>
      </article>`;
    }).join('') : '<p>Aún no hay comentarios para este curso.</p>';
    container.innerHTML = `<h2>Comentarios y calificaciones</h2>
      <p>Promedio: <strong>${portalEscape(average)}</strong> · ${Number(data.cantidad)} reseñas</p>
      <p id="resena-mensaje" role="status">${portalEscape(successMessage)}</p>
      ${data.puede_comentar
        ? `<form id="form-resena">
            <div class="field"><label for="resena-calificacion">Calificación</label>
              <select id="resena-calificacion" required>
                <option value="5">5 estrellas</option><option value="4">4 estrellas</option>
                <option value="3">3 estrellas</option><option value="2">2 estrellas</option>
                <option value="1">1 estrella</option>
              </select>
            </div>
            <div class="field"><label for="resena-comentario">Tu comentario</label>
              <textarea id="resena-comentario" maxlength="5000" required></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Publicar reseña</button>
          </form>`
        : (enrolled
          ? (completed ? '<p>Ya publicaste una reseña para este curso.</p>' : '<p>Podrás dejar una reseña al terminar todos los niveles.</p>')
          : '')}
      <div class="messages-list">${comments}</div>`;
    const form = document.getElementById('form-resena');
    if (form) form.addEventListener('submit', event => {
      event.preventDefault();
      portalRequest('comentarios', {
        method: 'POST',
        body: {
          curso_id: Number(courseId),
          calificacion: Number(document.getElementById('resena-calificacion').value),
          comentario: document.getElementById('resena-comentario').value
        }
      }).then(() => {
        portalLoadCourseComments(courseId, enrolled, true, 'Reseña guardada correctamente.');
      }).catch(error => portalShowError('resena-mensaje', error));
    });
  }).catch(error => {
    container.textContent = error.message || 'No se pudieron cargar las reseñas.';
  });
}

let portalStripe;
let portalStripeCard;
let portalStripeCardPromise;
let portalPurchaseInProgress = false;

function portalReadPendingStripe() {
  try {
    const pending = sessionStorage.getItem('cursotopia_pending_stripe');
    return pending ? JSON.parse(pending) : null;
  } catch (error) {
    sessionStorage.removeItem('cursotopia_pending_stripe');
    return null;
  }
}

function portalConfirmStripeIntent(intentId) {
  return portalRequest('confirmar-stripe', {
    method: 'POST',
    body: { payment_intent_id: intentId }
  });
}

function portalAttachStripeRecovery(courseId) {
  const pending = portalReadPendingStripe();
  const message = document.getElementById('compra-mensaje');
  if (!pending || String(pending.course_id) !== String(courseId) || !message) return;

  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'btn btn-primary btn-sm';
  button.textContent = 'Reintentar confirmación de pago';
  message.textContent = 'Stripe aprobó el pago, pero la confirmación no terminó. Reintenta para recuperar tu acceso. ';
  message.appendChild(button);
  button.addEventListener('click', () => {
    if (portalPurchaseInProgress) return;
    portalPurchaseInProgress = true;
    button.disabled = true;
    portalConfirmStripeIntent(pending.intent_id).then(() => {
      sessionStorage.removeItem('cursotopia_pending_stripe');
      window.location.reload();
    }).catch(error => {
      button.disabled = false;
      message.textContent = `${error.message || error} `;
      message.appendChild(button);
    }).then(() => {
      portalPurchaseInProgress = false;
    });
  });
}

function portalGetStripeCard() {
  if (portalStripeCard) return Promise.resolve(portalStripeCard);
  if (portalStripeCardPromise) return portalStripeCardPromise;
  portalStripeCardPromise = portalRequest('stripe-config').then(config => {
    if (typeof window.Stripe !== 'function') throw new Error('No se pudo cargar Stripe.js.');
    let cardContainer = document.getElementById('stripe-card');
    if (!cardContainer) {
      cardContainer = document.createElement('div');
      cardContainer.id = 'stripe-card';
      cardContainer.className = 'course-card course-body';
      const message = document.getElementById('compra-mensaje');
      (message ? message.parentNode : document.getElementById('detalle-curso')).appendChild(cardContainer);
    }
    portalStripe = window.Stripe(config.publishable_key);
    portalStripeCard = portalStripe.elements().create('card');
    portalStripeCard.mount('#stripe-card');
    return portalStripeCard;
  }).catch(error => {
    portalStripeCardPromise = null;
    throw error;
  });
  return portalStripeCardPromise;
}

function portalComprar(course, levelId) {
  if (portalPurchaseInProgress) return;
  portalPurchaseInProgress = true;
  const messageId = 'compra-mensaje';
  const pending = portalReadPendingStripe();
  if (pending) {
    if (String(pending.course_id) !== String(course.id)
      || String(pending.level_id) !== String(levelId)) {
      portalShowError(messageId, new Error('Hay un pago aprobado pendiente de confirmación. Regresa al curso donde lo realizaste antes de iniciar otra compra.'));
      portalPurchaseInProgress = false;
      return;
    }
    portalShowMessage(messageId, 'Recuperando la confirmación del pago...');
    portalConfirmStripeIntent(pending.intent_id).then(() => {
      sessionStorage.removeItem('cursotopia_pending_stripe');
      window.location.reload();
    }).catch(error => {
      portalShowError(messageId, error);
      portalAttachStripeRecovery(course.id);
    }).then(() => {
      portalPurchaseInProgress = false;
    });
    return;
  }

  const selectedLevel = (course.niveles || []).find(level => Number(level.id) === Number(levelId));
  const amount = course.modalidad_precio === 'curso' ? Number(course.costo) : Number(selectedLevel && selectedLevel.costo);
  const paymentSelect = document.getElementById('forma-pago');
  const selectedMethod = amount === 0
    ? 'gratis'
    : (paymentSelect ? paymentSelect.value : window.prompt('Escribe stripe o transferencia:', 'stripe'));

  if (!selectedMethod) {
    portalPurchaseInProgress = false;
    return;
  }
  portalShowMessage(messageId, 'Preparando compra...');
  const payload = { curso_id: Number(course.id), nivel_id: levelId, forma_pago: selectedMethod };

  const create = () => portalRequest('inscripciones', { method: 'POST', body: payload });
  const finishStripe = (purchase, card) => portalStripe.confirmCardPayment(purchase.client_secret, {
    payment_method: { card }
  }).then(result => {
    if (result.error) throw new Error(result.error.message || 'Stripe no pudo completar el pago.');
    const intentId = result.paymentIntent.id;
    return portalConfirmStripeIntent(intentId).catch(error => {
      sessionStorage.setItem('cursotopia_pending_stripe', JSON.stringify({
        intent_id: intentId,
        course_id: Number(course.id),
        level_id: levelId
      }));
      throw new Error('Stripe aprobó el pago, pero el servidor no pudo confirmar el acceso. Reintenta la confirmación sin volver a pagar.');
    });
  });

  if (selectedMethod === 'stripe') {
    portalGetStripeCard()
      .then(card => create().then(purchase => (
        purchase.estado === 'confirmado' ? purchase : finishStripe(purchase, card)
      )))
      .then(() => {
        sessionStorage.removeItem('cursotopia_pending_stripe');
        portalShowMessage(messageId, 'Pago confirmado. Actualizando inscripción...');
        window.location.reload();
      })
      .catch(error => {
        portalShowError(messageId, error);
        portalAttachStripeRecovery(course.id);
      }).then(() => {
        portalPurchaseInProgress = false;
      });
    return;
  }

  create().then(purchase => {
    if (purchase.estado === 'confirmado') {
      portalShowMessage(messageId, 'Inscripción gratuita confirmada.');
      window.location.reload();
    } else {
      portalShowMessage(messageId, 'Solicitud registrada. La transferencia quedará pendiente hasta que administración la valide.');
    }
  }).catch(error => portalShowError(messageId, error)).then(() => {
    portalPurchaseInProgress = false;
  });
}

function portalRenderStudentCourses() {
  const container = document.getElementById('mis-cursos');
  if (!container) return;
  portalRequest('mis-cursos').then(courses => {
    if (!courses.length) {
      container.innerHTML = '<p>Aún no tienes inscripciones. Explora el catálogo para comenzar.</p>';
      return;
    }
    container.innerHTML = courses.map(course => {
      const image = portalUrl(course.imagen) || '/Cursotopia/img/logo.png';
      const progress = Number(course.progreso) || 0;
      const certificate = course.certificado_id
        ? `<a class="btn btn-light btn-sm" href="diploma.html?certificado=${encodeURIComponent(course.certificado_id)}">Ver diploma</a>` : '';
      return `<article class="course-card">
        <div class="course-thumb-wrap"><img class="course-img" src="${image}" alt="${portalEscape(course.titulo)}"></div>
        <div class="course-body">
          <h3 class="course-title">${portalEscape(course.titulo)}</h3>
          <p class="instructor">${portalEscape(course.instructor)} · ${portalEscape(course.categoria)}</p>
          <span class="badge ${progress === 100 ? 'green' : 'purple'}">${progress}% completado</span>
          <p>Inscripción: ${portalDate(course.fecha_inscripcion)} · Último acceso: ${portalDate(course.ultima_fecha_ingreso)}</p>
          ${Number(course.pago_pendiente) > 0 ? `<p class="badge purple">Pago pendiente: ${portalMoney(course.pago_pendiente)}</p>` : ''}
          <div class="card-footer">
            <a class="btn btn-primary btn-sm" href="curso.html?id=${encodeURIComponent(course.curso_id)}">Continuar</a>
            ${certificate}
          </div>
        </div>
      </article>`;
    }).join('');
  }).catch(error => {
    container.innerHTML = `<p>${portalEscape(error.message)}</p>`;
  });
}

function portalRenderKardex() {
  const tbody = document.getElementById('kardex-cursos');
  if (!tbody) return;
  const start = document.getElementById('kardex-desde');
  const end = document.getElementById('kardex-hasta');
  const category = document.getElementById('kardex-categoria');
  const completed = document.getElementById('kardex-terminados');
  const active = document.getElementById('kardex-activo');
  const load = () => portalRequest('kardex', {
    query: {
      desde: start ? start.value : '',
      hasta: end ? end.value : '',
      categoria_id: category ? category.value : '',
      terminados: completed ? completed.value : 'todos',
      activo: active ? active.value : 'todos'
    }
  }).then(courses => {
    tbody.innerHTML = courses.length ? courses.map(course => `<tr>
      <td>${portalEscape(course.titulo)}</td>
      <td>${Number(course.progreso) || 0}%</td>
      <td>${portalDate(course.fecha_inscripcion)}</td>
      <td>${portalDate(course.ultima_fecha_ingreso)}</td>
      <td>${portalDate(course.fecha_terminacion)}</td>
      <td>${portalEscape(course.estado_inscripcion === 'completada' ? 'Completo' : 'Incompleto')}</td>
      <td>${Number(course.curso_activo) ? 'Activo' : 'Baja lógica'}</td>
      <td>${course.certificado_id
        ? `<a class="btn btn-light btn-sm" href="diploma.html?certificado=${encodeURIComponent(course.certificado_id)}">Diploma</a>`
        : 'No disponible'}</td>
    </tr>`).join('') : '<tr><td colspan="8">No hay inscripciones con esos filtros.</td></tr>';
  }).catch(error => {
    portalShowError('kardex-mensaje', error);
    tbody.innerHTML = `<tr><td colspan="8">${portalEscape(error.message)}</td></tr>`;
  });
  [start, end, category, completed, active].forEach(element => {
    if (element) element.addEventListener('change', load);
  });
  portalLoadReportCategories('kardex-categoria').then(load).catch(error => portalShowError('kardex-mensaje', error));
}

function portalRenderLevel() {
  const container = document.getElementById('contenido-nivel');
  if (!container) return;
  const params = new URLSearchParams(window.location.search);
  const courseId = params.get('curso_id');
  const levelId = params.get('nivel_id');
  portalRequest('nivel', { query: { curso_id: courseId, nivel_id: levelId } }).then(level => {
    const items = (level.contenidos || []).map(item => {
      const title = portalEscape(item.titulo || item.tipo);
      if (item.tipo === 'texto') return `<section><h3>${title}</h3><p>${portalEscape(item.contenido)}</p></section>`;
      if (item.tipo === 'imagen') {
        const url = portalUrl(item.archivo);
        return url ? `<section><h3>${title}</h3><img src="${url}" alt="${title}" style="max-width:100%"></section>` : '';
      }
      const resource = portalUrl(item.url || item.archivo);
      if (!resource) return '';
      const label = item.tipo === 'video' ? 'Abrir video' : item.tipo === 'pdf' ? 'Ver PDF' : 'Abrir enlace';
      return `<section><h3>${title}</h3><a href="${resource}" target="_blank" rel="noopener noreferrer">${label}</a></section>`;
    }).join('');
    container.innerHTML = `<h1 class="page-title">${portalEscape(level.curso_titulo)}: ${portalEscape(level.titulo)}</h1>
      <p>${portalEscape(level.descripcion || '')}</p>${items}
      <button id="marcar-nivel" class="btn btn-primary">Marcar nivel como completado</button>
      <p id="avance-mensaje" role="status"></p>`;
    document.getElementById('marcar-nivel').addEventListener('click', () => {
      portalRequest('avance', {
        method: 'POST',
        body: { curso_id: Number(courseId), nivel_id: Number(levelId), porcentaje: 100 }
      }).then(result => {
        if (result.certificado_id) {
          portalShowMessage('avance-mensaje', '¡Curso completado! Tu diploma está disponible.');
          const link = document.createElement('a');
          link.href = `diploma.html?certificado=${encodeURIComponent(result.certificado_id)}`;
          link.className = 'btn btn-light';
          link.textContent = 'Ver diploma';
          document.getElementById('avance-mensaje').appendChild(link);
        } else {
          portalShowMessage('avance-mensaje', 'Avance guardado.');
        }
      }).catch(error => portalShowError('avance-mensaje', error));
    });
  }).catch(error => portalShowError('contenido-nivel', error));
}

function portalRenderCertificate() {
  const container = document.getElementById('diploma-datos');
  if (!container) return;
  const certificateId = new URLSearchParams(window.location.search).get('certificado');
  if (!certificateId) {
    portalShowError('diploma-mensaje', new Error('Falta el identificador del certificado.'));
    return;
  }
  portalRequest('certificado', { query: { id: certificateId } }).then(certificate => {
    document.getElementById('diploma-nombre-alumno').textContent = certificate.nombre_alumno;
    document.getElementById('diploma-curso').textContent = certificate.nombre_curso;
    document.getElementById('diploma-certificador').textContent = certificate.nombre_certificador;
    document.getElementById('diploma-fecha').textContent = portalDate(certificate.fecha_terminacion);
    document.getElementById('diploma-folio').textContent = certificate.folio;
  }).catch(error => portalShowError('diploma-mensaje', error));
}

function portalRenderMessages() {
  const container = document.getElementById('mensajes-contenido');
  if (!container) return;
  const params = new URLSearchParams(window.location.search);
  const inbox = document.getElementById('mensajes-bandeja');
  const form = document.getElementById('form-mensaje');
  let selected = null;
  let inboxItems = [];
  const load = () => {
    if (!selected) return Promise.resolve();
    return portalRequest('mensajes', {
      query: { curso_id: selected.curso_id, usuario_id: selected.usuario_id }
    }).then(conversation => {
      document.getElementById('mensajes-curso').textContent =
        `${conversation.curso} — conversación con ${conversation.participante.nombre}`;
      if (form) form.hidden = false;
      const messages = conversation.mensajes || [];
      container.innerHTML = messages.length ? messages.map(message => {
        const own = Number(message.remitente_id) === Number(conversation.usuario_id);
        const avatar = portalAvatar(own ? message.avatar_remitente : message.avatar_destinatario);
        return `<article class="message-item ${own ? 'own' : ''}">
          <img class="message-avatar" src="${avatar}" alt="${portalEscape(message.remitente)}">
          <div class="message-bubble">
            <strong>${portalEscape(message.remitente)}</strong>
            <div>${portalEscape(message.mensaje)}</div>
            <small class="message-meta">${portalDateTime(message.fecha_envio)}</small>
          </div>
        </article>`;
      }).join('') : '<p>Aún no hay mensajes. Inicia la conversación.</p>';
      container.scrollTop = container.scrollHeight;
      return loadInbox();
    }).catch(error => {
      portalShowError('mensajes-mensaje', error);
      container.textContent = '';
    });
  };
  const loadInbox = () => portalRequest('bandeja-mensajes').then(items => {
    inboxItems = items;
    if (!inbox) return;
    inbox.innerHTML = items.length ? items.map(item => {
      const isSelected = selected && Number(selected.curso_id) === Number(item.curso_id)
        && Number(selected.usuario_id) === Number(item.usuario_id);
      return `<button type="button" class="inbox-item ${isSelected ? 'selected' : ''}"
          data-course-id="${portalEscape(item.curso_id)}" data-user-id="${portalEscape(item.usuario_id)}">
        <img src="${portalAvatar(item.avatar)}" alt="">
        <span><strong>${portalEscape(item.participante)}</strong>
          <small>${portalEscape(item.curso)} · ${portalEscape(item.ultimo_mensaje || 'Sin mensajes todavía')}</small>
          <small>${portalDateTime(item.fecha_ultimo_mensaje)}</small></span>
        ${Number(item.no_leidos) ? `<span class="unread-count">${Number(item.no_leidos)}</span>` : ''}
      </button>`;
    }).join('') : '<p>No tienes conversaciones disponibles. Inscríbete en un curso para contactar a su instructor.</p>';
    inbox.querySelectorAll('.inbox-item').forEach(button => button.addEventListener('click', () => {
      selected = { curso_id: Number(button.dataset.courseId), usuario_id: Number(button.dataset.userId) };
      const url = new URL(window.location.href);
      url.searchParams.set('curso_id', selected.curso_id);
      url.searchParams.set('usuario_id', selected.usuario_id);
      window.history.replaceState({}, '', url);
      portalShowMessage('mensajes-mensaje', '');
      load();
    }));
  }).catch(error => portalShowError('mensajes-mensaje', error));

  const requestedCourse = params.get('curso_id');
  const requestedUser = params.get('usuario_id');
  if (requestedCourse && requestedUser) {
    selected = { curso_id: Number(requestedCourse), usuario_id: Number(requestedUser) };
  }
  if (form) form.addEventListener('submit', event => {
    event.preventDefault();
    if (!selected) return;
    const button = form.querySelector('button[type="submit"]');
    button.disabled = true;
    portalRequest('mensajes', {
      method: 'POST',
      body: {
        curso_id: selected.curso_id,
        destinatario_id: selected.usuario_id,
        mensaje: document.getElementById('mensaje-texto').value
      }
    }).then(result => {
      form.reset();
      portalShowMessage('mensajes-mensaje', result.mensaje);
      return load();
    }).catch(error => portalShowError('mensajes-mensaje', error)).then(() => {
      button.disabled = false;
    });
  });
  loadInbox().then(() => {
    if (selected) {
      const exists = inboxItems.some(item => Number(item.curso_id) === selected.curso_id
        && Number(item.usuario_id) === selected.usuario_id);
      if (exists) load();
      else portalShowError('mensajes-mensaje', new Error('La conversación no está disponible en tu bandeja.'));
    }
  });
  window.setInterval(() => {
    loadInbox();
    if (selected) load();
  }, 15000);
}

function portalRenderProfile() {
  const form = document.getElementById('form-perfil');
  if (!form) return;
  const dateInput = document.getElementById('perfil-fecha-nacimiento');
  let perfilGuardadoEnEstaSesion = false;
  if (dateInput) dateInput.max = new Date().toISOString().slice(0, 10);
  const load = () => portalRequest('perfil').then(profile => {
    document.getElementById('perfil-avatar').src = portalAvatar(profile.foto);
    document.getElementById('perfil-nombre').value = profile.nombre || '';
    document.getElementById('perfil-email').value = profile.email || '';
    document.getElementById('perfil-genero').value = profile.genero || '';
    document.getElementById('perfil-fecha-nacimiento').value = profile.fecha_nacimiento || '';
    document.getElementById('perfil-foto').value = profile.foto || '';
    document.getElementById('perfil-fecha-ingreso').textContent = portalDateTime(profile.fecha_ingreso);
    document.getElementById('perfil-fecha-actualizacion').textContent = portalDateTime(profile.fecha_actualizacion);
    if (!perfilGuardadoEnEstaSesion && window.sessionStorage.getItem('perfil_actualizado') === '1') {
      window.sessionStorage.removeItem('perfil_actualizado');
      portalShowMessage('perfil-mensaje', 'Perfil actualizado correctamente.');
    }
  }).catch(error => portalShowError('perfil-mensaje', error));
  form.addEventListener('submit', async event => {
    event.preventDefault();
    try {
      await portalWaitForUploads(form);
      const password = document.getElementById('perfil-password').value;
      if (password && !/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/.test(password)) {
        throw new Error('La contraseña debe tener 8 caracteres, una mayúscula, un número y un carácter especial.');
      }
      const photoInput = document.getElementById('perfil-foto');
      const photoFile = form.querySelector('input[type="file"][data-upload-target="perfil-foto"]');
      const photoUrl = photoInput.value.trim();
      if (photoFile && photoFile.files.length && !/^\/Cursotopia\/uploads\/avatars\/[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp)$/i.test(photoUrl)) {
        throw new Error('La imagen local no se cargó correctamente. Vuelve a seleccionarla antes de guardar.');
      }
      if (photoUrl && !(/^https?:\/\/\S+$/i.test(photoUrl)
          || (/^\/?[A-Za-z0-9._/-]+$/.test(photoUrl) && !photoUrl.includes('..')))) {
        throw new Error('La foto debe ser una URL http(s) o una ruta relativa válida.');
      }
      const body = {
        nombre: document.getElementById('perfil-nombre').value.trim(),
        email: document.getElementById('perfil-email').value.trim(),
        genero: document.getElementById('perfil-genero').value || null,
        fecha_nacimiento: dateInput.value || null,
        foto: photoUrl || '/Cursotopia/img/logo.png'
      };
      if (password) body.password = password;
      const result = await portalRequest('perfil', { method: 'PUT', body });
      perfilGuardadoEnEstaSesion = true;
      window.sessionStorage.setItem('perfil_actualizado', '1');
      const currentUser = portalCurrentUser();
      if (currentUser) {
        currentUser.name = body.nombre;
        currentUser.email = body.email;
        window.localStorage.setItem('usuario_sesion', JSON.stringify(currentUser));
      }
      form.reset();
      portalShowMessage('perfil-mensaje', result.mensaje);
      await load();
    } catch (error) {
      portalShowError('perfil-mensaje', error);
    }
  });
  load();
}

function portalBindUploads(root = document) {
  root.querySelectorAll('input[type="file"][data-upload-target]').forEach(fileInput => {
    fileInput.addEventListener('change', () => {
      if (fileInput.files.length) portalStartUpload(fileInput);
      else {
        fileInput._uploadPromise = null;
        fileInput._uploadFile = null;
        fileInput.dataset.uploadError = '';
      }
    });
  });
  const profilePhotoUrl = document.getElementById('perfil-foto');
  if (profilePhotoUrl) {
    profilePhotoUrl.addEventListener('input', () => {
      const avatar = document.getElementById('perfil-avatar');
      if (avatar) avatar.src = portalAvatar(profilePhotoUrl.value);
    });
  }
}

function portalStartUpload(fileInput) {
  const file = fileInput.files && fileInput.files[0];
  if (!file) return Promise.resolve('');
  const targetName = fileInput.dataset.uploadTarget;
  const scope = fileInput.closest('.nivel-editor') || document;
  const target = document.getElementById(targetName) || scope.querySelector(`[name="${targetName}"]`);
  const messageId = fileInput.closest('#form-curso') ? 'instructor-mensaje' : 'perfil-mensaje';
  if (!target) {
    const error = new Error('No se encontró el campo para colocar la ruta del archivo.');
    fileInput.dataset.uploadError = '1';
    portalShowError(messageId, error);
    fileInput._uploadPromise = Promise.reject(error);
    fileInput._uploadPromise.catch(() => {});
    return fileInput._uploadPromise;
  }
  if (!fileInput.dataset.manualOverrideBound) {
    target.addEventListener('input', () => {
      if (target.value.trim()) fileInput.dataset.uploadError = '';
    });
    fileInput.dataset.manualOverrideBound = '1';
  }
  fileInput.dataset.uploadError = '';
  fileInput._uploadFile = file;
  fileInput._uploadPromise = subirArchivoLocal(fileInput, fileInput.dataset.uploadType)
    .then(url => {
      if (typeof url !== 'string' || !url.trim()) {
        throw new Error('El servidor no devolvió la ruta del archivo subido.');
      }
      target.value = url.trim();
      if (target.id === 'perfil-foto') {
        document.getElementById('perfil-avatar').src = portalAvatar(url);
      }
      portalShowMessage(messageId, 'Archivo cargado correctamente.');
      return url.trim();
    })
    .catch(error => {
      fileInput.dataset.uploadError = '1';
      portalShowError(messageId, error);
      throw error;
    });
  fileInput._uploadPromise.catch(() => {});
  return fileInput._uploadPromise;
}

async function portalWaitForUploads(form) {
  const inputs = Array.from(form.querySelectorAll('input[type="file"][data-upload-target]'));
  inputs.forEach(input => {
    if (input.files.length && (!input._uploadPromise || input._uploadFile !== input.files[0])) {
      portalStartUpload(input);
    }
  });
  const pending = inputs.filter(input => input._uploadPromise);
  if (pending.length) await Promise.all(pending.map(input => input._uploadPromise));
  if (inputs.some(input => input.dataset.uploadError === '1')) {
    throw new Error('Corrige el error de carga de archivos antes de continuar.');
  }
}

function portalAddLevelEditor() {
  const container = document.getElementById('niveles-curso');
  if (!container) return;
  const template = document.getElementById('plantilla-nivel');
  container.appendChild(template.content.cloneNode(true));
  const editor = container.lastElementChild;
  portalBindUploads(editor);
  const remove = editor && editor.querySelector('.quitar-nivel');
  if (remove) remove.addEventListener('click', () => {
    if (window.confirm('¿Quitar este nivel del formulario?')) editor.remove();
  });
}

function portalReadLevels() {
  return Array.from(document.querySelectorAll('.nivel-editor')).map((element, index) => {
    const value = name => element.querySelector(`[name="${name}"]`).value.trim();
    const contents = [{
      tipo: 'video',
      titulo: `Video del nivel ${index + 1}`,
      url: value('video_url'),
      obligatorio: 1
    }];
    if (value('texto')) contents.push({ tipo: 'texto', titulo: 'Contenido', contenido: value('texto') });
    if (value('pdf_url')) contents.push({ tipo: 'pdf', titulo: 'Material PDF', archivo: value('pdf_url') });
    if (value('enlace_url')) contents.push({ tipo: 'enlace', titulo: 'Enlace complementario', url: value('enlace_url') });
    if (value('imagen_url')) contents.push({ tipo: 'imagen', titulo: 'Imagen del nivel', archivo: value('imagen_url') });
    return {
      titulo: value('titulo'),
      descripcion: value('descripcion'),
      costo: value('costo') || 0,
      contenidos: contents
    };
  });
}

function portalRenderInstructor() {
  const list = document.getElementById('instructor-cursos');
  if (!list) return;
  const salesCourses = document.getElementById('instructor-ventas-cursos');
  const salesForms = document.getElementById('instructor-ventas-formas');
  const salesStudents = document.getElementById('instructor-ventas-alumnos');
  const salesStart = document.getElementById('ventas-desde');
  const salesEnd = document.getElementById('ventas-hasta');
  const salesCategory = document.getElementById('ventas-categoria');
  const salesActive = document.getElementById('ventas-activo');
  const categorySelect = document.getElementById('curso-categoria');
  const form = document.getElementById('form-curso');
  const loadSales = () => {
    const query = {
      desde: salesStart ? salesStart.value : '',
      hasta: salesEnd ? salesEnd.value : '',
      categoria_id: salesCategory ? salesCategory.value : '',
      activo: salesActive ? salesActive.value : 'todos'
    };
    portalRequest('reporte-ventas-instructor', { query }).then(rows => {
      const courses = new Map();
      const methods = new Map();
      let totalGeneral = 0;
      rows.forEach(row => {
        if (!courses.has(String(row.curso_id))) {
          courses.set(String(row.curso_id), {
            id: row.curso_id,
            name: row.curso,
            category: row.categoria,
            active: Number(row.curso_activo),
            students: new Map(),
            revenue: 0
          });
        }
        const course = courses.get(String(row.curso_id));
        course.students.set(String(row.inscripcion_id), {
          id: row.inscripcion_id,
          level: Number(row.nivel_actual) || 0,
          progress: Number(row.avance_promedio) || 0
        });
        if (row.pago_id) {
          const amount = Number(row.monto) || 0;
          course.revenue += amount;
          totalGeneral += amount;
          const method = row.forma_pago || 'otro';
          methods.set(method, (methods.get(method) || 0) + amount);
        }
      });

      const courseRows = Array.from(courses.values());
      if (salesCourses) {
        salesCourses.innerHTML = courseRows.length ? courseRows.map(course => {
          const students = Array.from(course.students.values());
          const averageLevel = students.length
            ? students.reduce((sum, student) => sum + student.level, 0) / students.length
            : 0;
          return `<tr>
            <td>${portalEscape(course.name)}<small class="message-meta">${portalEscape(course.category)}</small></td>
            <td>${students.length}</td><td>${averageLevel.toFixed(2)}</td>
            <td>${portalMoney(course.revenue)}</td><td>${course.active ? 'Activo' : 'Baja lógica'}</td>
          </tr>`;
        }).join('') : '<tr><td colspan="5">No hay alumnos con esos filtros.</td></tr>';
      }

      if (salesForms) {
        const formRows = Array.from(methods.entries()).map(([method, total]) =>
          `<tr><td>${portalEscape(portalPaymentMethod(method))}</td><td>${portalMoney(total)}</td></tr>`
        ).join('');
        salesForms.innerHTML = formRows
          + `<tr><th>Total general</th><th>${portalMoney(totalGeneral)}</th></tr>`;
      }

      if (salesStudents) {
        salesStudents.innerHTML = rows.length ? rows.map(row => `<tr>
          <td>${portalEscape(row.curso)}${row.nivel_pagado ? ` — ${portalEscape(row.nivel_pagado)}` : ''}</td>
          <td>${portalEscape(row.estudiante)}<small class="message-meta">${portalEscape(row.email)}</small></td>
          <td>${portalDate(row.fecha_inscripcion)}</td>
          <td>${Number(row.nivel_actual) || 0} · ${Number(row.avance_promedio) || 0}%</td>
          <td>${portalMoney(row.monto)}</td>
          <td>${portalEscape(portalPaymentMethod(row.forma_pago))}</td>
          <td><a class="btn btn-outline btn-sm" href="mensajes.html?curso_id=${encodeURIComponent(row.curso_id)}&usuario_id=${encodeURIComponent(row.estudiante_id)}">Mensaje</a></td>
        </tr>`).join('') : '<tr><td colspan="7">No hay inscripciones con esos filtros.</td></tr>';
      }
      portalShowMessage('ventas-mensaje', `Reporte actualizado. Total general: ${portalMoney(totalGeneral)}.`);
    }).catch(error => {
      portalShowError('ventas-mensaje', error);
      if (salesCourses) salesCourses.innerHTML = `<tr><td colspan="5">${portalEscape(error.message)}</td></tr>`;
      if (salesForms) salesForms.innerHTML = `<tr><td colspan="2">${portalEscape(error.message)}</td></tr>`;
      if (salesStudents) salesStudents.innerHTML = `<tr><td colspan="7">${portalEscape(error.message)}</td></tr>`;
    });
  };
  const load = () => portalRequest('mis-cursos-instructor').then(courses => {
    list.innerHTML = courses.length ? courses.map(course => `<article class="course-card course-body">
      <h3>${portalEscape(course.titulo)}</h3>
      <p>${portalEscape(course.categoria)} · ${course.modalidad_precio === 'curso' ? portalMoney(course.costo) : 'Precio por nivel'}</p>
      <p>${Number(course.cantidad_niveles)} niveles · ${Number(course.activo) === 1 ? 'Activo' : 'Baja lógica'}</p>
      <div>${(course.niveles || []).map(level => `<div class="level-admin-row">
        <span>${Number(level.numero_orden)}. ${portalEscape(level.titulo)} (${portalMoney(level.costo)}) ${Number(level.activo) ? '' : '— Inactivo'}</span>
        ${Number(level.activo) ? `<button type="button" class="btn btn-outline btn-sm editar-nivel" data-id="${level.id}" data-title="${portalEscape(level.titulo)}" data-cost="${level.costo}">Editar</button>
        <button type="button" class="btn btn-outline btn-sm baja-nivel" data-id="${level.id}">Desactivar</button>` : ''}
      </div>`).join('')}</div>
      <button type="button" class="btn btn-outline btn-sm editar-curso" data-id="${course.id}" data-title="${portalEscape(course.titulo)}">Editar curso</button>
      ${Number(course.activo) ? `<button type="button" class="btn btn-outline btn-sm baja-curso" data-id="${course.id}">Dar de baja</button>` : ''}
      ${Number(course.activo) ? `<button type="button" class="btn btn-primary btn-sm agregar-nivel" data-id="${course.id}">Agregar nivel</button>` : ''}
    </article>`).join('') : '<p>Aún no has creado cursos.</p>';

    list.querySelectorAll('.baja-curso').forEach(button => button.addEventListener('click', () => {
      if (!window.confirm('¿Dar de baja este curso? Se conservará en Kardex y reportes.')) return;
      portalRequest('cursos', { method: 'DELETE', query: { id: button.dataset.id } })
        .then(() => {
          portalShowMessage('instructor-mensaje', 'Curso dado de baja; se conservó en el historial.');
          return load();
        }).catch(error => portalShowError('instructor-mensaje', error));
    }));
    list.querySelectorAll('.baja-nivel').forEach(button => button.addEventListener('click', () => {
      if (!window.confirm('¿Desactivar este nivel?')) return;
      portalRequest('niveles', { method: 'DELETE', query: { id: button.dataset.id } })
        .then(() => {
          portalShowMessage('instructor-mensaje', 'Nivel desactivado.');
          return load();
        }).catch(error => portalShowError('instructor-mensaje', error));
    }));
    list.querySelectorAll('.editar-curso').forEach(button => button.addEventListener('click', () => {
      const title = window.prompt('Nuevo título del curso:', button.dataset.title);
      if (title === null || !title.trim()) return;
      portalRequest('cursos', {
        method: 'PUT',
        query: { id: button.dataset.id },
        body: { titulo: title.trim() }
      }).then(() => {
        portalShowMessage('instructor-mensaje', 'Curso actualizado.');
        return load();
      }).catch(error => portalShowError('instructor-mensaje', error));
    }));
    list.querySelectorAll('.editar-nivel').forEach(button => button.addEventListener('click', () => {
      const title = window.prompt('Título del nivel:', button.dataset.title);
      if (title === null || !title.trim()) return;
      const cost = window.prompt('Costo del nivel (MXN):', button.dataset.cost);
      if (cost === null) return;
      portalRequest('niveles', {
        method: 'PUT',
        query: { id: button.dataset.id },
        body: { titulo: title.trim(), costo }
      }).then(() => {
        portalShowMessage('instructor-mensaje', 'Nivel actualizado.');
        return load();
      }).catch(error => portalShowError('instructor-mensaje', error));
    }));
    list.querySelectorAll('.agregar-nivel').forEach(button => button.addEventListener('click', () => {
      const title = window.prompt('Título del nuevo nivel:');
      if (title === null || !title.trim()) return;
      const video = window.prompt('URL del video obligatorio:');
      if (video === null || !video.trim()) return;
      const cost = window.prompt('Costo del nivel (MXN):', '0');
      if (cost === null) return;
      portalRequest('niveles', {
        method: 'POST',
        body: {
          curso_id: Number(button.dataset.id),
          titulo: title.trim(),
          costo,
          contenidos: [{ tipo: 'video', titulo: 'Video del nivel', url: video.trim(), obligatorio: 1 }]
        }
      }).then(() => {
        portalShowMessage('instructor-mensaje', 'Nivel agregado.');
        return load();
      }).catch(error => portalShowError('instructor-mensaje', error));
    }));
  }).catch(error => portalShowError('instructor-mensaje', error));
  [salesStart, salesEnd, salesCategory, salesActive].forEach(element => {
    if (element) element.addEventListener('change', loadSales);
  });
  portalLoadReportCategories('ventas-categoria').then(loadSales).catch(error => portalShowError('ventas-mensaje', error));

  portalLoadCategories('curso-categoria', false, false).then(() => {
    portalAddLevelEditor();
    load();
  }).catch(error => portalShowError('instructor-mensaje', error));

  const addLevel = document.getElementById('agregar-nivel-form');
  if (addLevel) addLevel.addEventListener('click', portalAddLevelEditor);
  if (form) form.addEventListener('submit', async event => {
    event.preventDefault();
    try {
      await portalWaitForUploads(form);
      const mode = document.getElementById('curso-modalidad').value;
      const payload = {
        titulo: document.getElementById('curso-titulo').value.trim(),
        imagen: document.getElementById('curso-imagen').value.trim(),
        descripcion: document.getElementById('curso-descripcion').value.trim(),
        costo: mode === 'curso' ? document.getElementById('curso-costo').value : 0,
        modalidad_precio: mode,
        categoria_id: Number(categorySelect.value),
        niveles: portalReadLevels()
      };
      await portalRequest('cursos', { method: 'POST', body: payload });
      form.reset();
      document.getElementById('niveles-curso').innerHTML = '';
      portalAddLevelEditor();
      portalShowMessage('instructor-mensaje', 'Curso publicado.');
      load();
    } catch (error) {
      portalShowError('instructor-mensaje', error);
    }
  });
}

function portalRenderAdmin() {
  const list = document.getElementById('admin-categorias');
  if (!list) return;
  const form = document.getElementById('form-categoria');
  const reportType = document.getElementById('reporte-usuarios-tipo');
  const reportHead = document.getElementById('reporte-usuarios-head');
  const reportBody = document.getElementById('reporte-usuarios-body');
  const usersBody = document.getElementById('admin-usuarios');
  const commentsBody = document.getElementById('admin-comentarios');

  const loadAdminUsers = () => {
    if (!usersBody) return Promise.resolve();
    usersBody.innerHTML = '<tr><td colspan="5">Cargando usuarios...</td></tr>';
    return portalRequest('usuarios').then(users => {
      usersBody.innerHTML = users.length ? users.map(user => {
        const isCurrentUser = user.es_usuario_actual === true;
        const isActive = Number(user.activo) === 1;
        const isBlocked = Number(user.bloqueado) === 1;
        const roleLabels = { admin: 'Administrador', teacher: 'Instructor', student: 'Estudiante' };
        const status = isBlocked
          ? { label: isActive ? 'Bloqueado' : 'Bloqueado e inactivo', className: 'red' }
          : isActive
            ? { label: 'Activo', className: 'green' }
            : { label: 'Inactivo', className: 'purple' };
        let action = '—';
        if (isCurrentUser) {
          action = 'Cuenta actual';
        } else if (isBlocked) {
          action = `<button type="button" class="btn btn-outline btn-sm accion-usuario" data-action="unblock" data-id="${portalEscape(user.id)}" data-name="${portalEscape(user.nombre)}">Desbloquear</button>`;
        } else if (isActive) {
          action = `<button type="button" class="btn btn-outline btn-sm accion-usuario" data-action="block" data-id="${portalEscape(user.id)}" data-name="${portalEscape(user.nombre)}">Bloquear</button>`;
        } else {
          action = 'Inactivo; sin acciones disponibles';
        }
        return `<tr>
          <td>${portalEscape(user.nombre)}</td>
          <td>${portalEscape(user.email)}</td>
          <td>${portalEscape(roleLabels[user.rol] || user.rol)}</td>
          <td><span class="badge ${status.className}">${status.label}</span></td>
          <td>${action}</td>
        </tr>`;
      }).join('') : '<tr><td colspan="5">No hay usuarios registrados.</td></tr>';

      usersBody.querySelectorAll('.accion-usuario').forEach(button => button.addEventListener('click', () => {
        const isBlocking = button.dataset.action === 'block';
        const operation = isBlocking ? 'bloquear-usuario' : 'desbloquear-usuario';
        const confirmation = isBlocking
          ? `¿Bloquear a ${button.dataset.name}? No podrá iniciar sesión hasta que un administrador lo desbloquee.`
          : `¿Desbloquear a ${button.dataset.name}?`;
        if (!window.confirm(confirmation)) return;

        button.disabled = true;
        portalRequest(operation, {
          method: 'POST',
          body: { id: Number(button.dataset.id) }
        }).then(result => {
          portalShowMessage('admin-usuarios-mensaje', result.mensaje);
          return loadAdminUsers();
        }).catch(error => {
          button.disabled = false;
          portalShowError('admin-usuarios-mensaje', error);
        });
      }));
    }).catch(error => {
      usersBody.innerHTML = `<tr><td colspan="5">${portalEscape(error.message)}</td></tr>`;
      portalShowError('admin-usuarios-mensaje', error);
    });
  };

  const loadUserReport = () => {
    if (!reportType || !reportBody) return;
    portalRequest('reporte-usuarios', { query: { tipo: reportType.value } }).then(users => {
      if (reportType.value === 'teacher') {
        reportHead.innerHTML = '<tr><th>Usuario (correo)</th><th>Nombre</th><th>Fecha de ingreso</th><th>Cursos creados</th><th>Ganancias</th></tr>';
        reportBody.innerHTML = users.length ? users.map(user => `<tr>
          <td>${portalEscape(user.usuario)}</td><td>${portalEscape(user.nombre)}</td>
          <td>${portalDate(user.fecha_ingreso)}</td><td>${Number(user.cantidad_cursos)}</td>
          <td>${portalMoney(user.ganancias)}</td>
        </tr>`).join('') : '<tr><td colspan="5">No hay instructores activos.</td></tr>';
      } else {
        reportHead.innerHTML = '<tr><th>Usuario (correo)</th><th>Nombre</th><th>Fecha de ingreso</th><th>Cursos inscritos</th><th>Cursos terminados</th><th>Terminados</th></tr>';
        reportBody.innerHTML = users.length ? users.map(user => `<tr>
          <td>${portalEscape(user.usuario)}</td><td>${portalEscape(user.nombre)}</td>
          <td>${portalDate(user.fecha_ingreso)}</td><td>${Number(user.cursos_inscritos)}</td>
          <td>${Number(user.cursos_terminados)}</td><td>${Number(user.porcentaje_terminados).toFixed(2)}%</td>
        </tr>`).join('') : '<tr><td colspan="6">No hay estudiantes activos.</td></tr>';
      }
      portalShowMessage('reporte-usuarios-mensaje', 'Reporte actualizado.');
    }).catch(error => {
      portalShowError('reporte-usuarios-mensaje', error);
      reportBody.innerHTML = `<tr><td colspan="6">${portalEscape(error.message)}</td></tr>`;
    });
  };

  const loadAdminComments = () => {
    if (!commentsBody) return;
    portalRequest('comentarios-admin').then(comments => {
      commentsBody.innerHTML = comments.length ? comments.map(comment => `<tr>
        <td>${portalEscape(comment.curso)}</td>
        <td>${portalEscape(comment.estudiante)}</td>
        <td>${portalEscape(comment.comentario)}</td>
        <td>${Number(comment.calificacion)} / 5</td>
        <td>${Number(comment.eliminado)
          ? `Eliminado: ${portalEscape(comment.causa_eliminacion)}`
          : 'Visible'}</td>
        <td>${portalDateTime(comment.eliminado ? comment.fecha_eliminacion : comment.fecha_creacion)}</td>
        <td>${Number(comment.eliminado) ? '—' : `<button type="button" class="btn btn-outline btn-sm eliminar-comentario" data-id="${comment.id}">Eliminar</button>`}</td>
      </tr>`).join('') : '<tr><td colspan="7">No hay comentarios.</td></tr>';

      commentsBody.querySelectorAll('.eliminar-comentario').forEach(button => button.addEventListener('click', () => {
        if (!window.confirm('¿Eliminar lógicamente este comentario? Se conservará el registro y se mostrará una leyenda sustituta.')) return;
        const cause = window.prompt('Indica la causa de eliminación (máximo 500 caracteres):');
        if (cause === null) return;
        portalRequest('comentario', {
          method: 'DELETE',
          query: { id: button.dataset.id },
          body: { causa: cause }
        }).then(result => {
          portalShowMessage('admin-mensaje', result.mensaje);
          loadAdminComments();
        }).catch(error => portalShowError('admin-mensaje', error));
      }));
    }).catch(error => {
      commentsBody.innerHTML = `<tr><td colspan="7">${portalEscape(error.message)}</td></tr>`;
    });
  };

  const loadCategories = () => portalRequest('categorias-admin').then(categories => {
    list.innerHTML = categories.length ? categories.map(category => `<tr>
      <td>${portalEscape(category.nombre)}</td><td>${portalEscape(category.creador)}</td>
      <td>${portalDateTime(category.fecha_creacion)}</td><td>${Number(category.activo) ? 'Activa' : 'Inactiva'}</td>
      <td><button class="btn btn-outline btn-sm categoria-editar" data-id="${category.id}" data-name="${portalEscape(category.nombre)}" data-description="${portalEscape(category.descripcion || '')}">Editar</button>
      ${Number(category.activo) ? `<button class="btn btn-outline btn-sm categoria-eliminar" data-id="${category.id}">Desactivar</button>` : ''}</td>
    </tr>`).join('') : '<tr><td colspan="5">No hay categorías.</td></tr>';
    list.querySelectorAll('.categoria-editar').forEach(button => button.addEventListener('click', () => {
      const name = window.prompt('Nombre de categoría:', button.dataset.name);
      if (name === null || !name.trim()) return;
      const description = window.prompt('Descripción:', button.dataset.description);
      if (description === null) return;
      portalRequest('categorias', {
        method: 'PUT',
        query: { id: button.dataset.id },
        body: { nombre: name.trim(), descripcion: description }
      }).then(() => {
        portalShowMessage('admin-mensaje', 'Categoría actualizada.');
        return loadCategories();
      }).catch(error => portalShowError('admin-mensaje', error));
    }));
    list.querySelectorAll('.categoria-eliminar').forEach(button => button.addEventListener('click', () => {
      if (!window.confirm('¿Desactivar esta categoría? Los cursos históricos se conservarán.')) return;
      portalRequest('categorias', { method: 'DELETE', query: { id: button.dataset.id } })
        .then(() => {
          portalShowMessage('admin-mensaje', 'Categoría desactivada.');
          return loadCategories();
        }).catch(error => portalShowError('admin-mensaje', error));
    }));
  }).catch(error => portalShowError('admin-mensaje', error));

  if (form) form.addEventListener('submit', event => {
    event.preventDefault();
    portalRequest('categorias', {
      method: 'POST',
      body: {
        nombre: document.getElementById('categoria-nombre').value.trim(),
        descripcion: document.getElementById('categoria-descripcion').value.trim()
      }
    }).then(() => {
      form.reset();
      portalShowMessage('admin-mensaje', 'Categoría guardada.');
      loadCategories();
    }).catch(error => portalShowError('admin-mensaje', error));
  });

  if (reportType) reportType.addEventListener('change', loadUserReport);
  const transfers = document.getElementById('pagos-transferencia');
  const loadTransfers = () => {
    if (!transfers) return;
    portalRequest('pagos-pendientes').then(payments => {
      transfers.innerHTML = payments.length ? payments.map(payment => `<tr>
        <td>${portalEscape(payment.estudiante)} (${portalEscape(payment.email)})</td>
        <td>${portalEscape(payment.curso)}${payment.nivel ? ` — ${portalEscape(payment.nivel)}` : ''}</td>
        <td>${portalMoney(payment.monto)}</td><td>${portalDate(payment.fecha_creacion)}</td>
        <td><button class="btn btn-primary btn-sm validar-transferencia" data-id="${payment.id}">Confirmar transferencia</button></td>
      </tr>`).join('') : '<tr><td colspan="5">No hay transferencias pendientes.</td></tr>';
      transfers.querySelectorAll('.validar-transferencia').forEach(button => button.addEventListener('click', () => {
        if (!window.confirm('Confirma que verificaste el depósito bancario.')) return;
        portalRequest('confirmar-transferencia', {
          method: 'POST',
          body: { pago_id: Number(button.dataset.id) }
        }).then(() => {
          portalShowMessage('admin-mensaje', 'Transferencia confirmada.');
          loadTransfers();
        }).catch(error => portalShowError('admin-mensaje', error));
      }));
    }).catch(error => portalShowError('admin-mensaje', error));
  };
  loadTransfers();
  loadCategories();
  loadAdminUsers();
  loadUserReport();
  loadAdminComments();
}

document.addEventListener('DOMContentLoaded', () => {
  portalRenderCatalog();
  portalRenderCourseDetail();
  portalRenderStudentCourses();
  portalRenderKardex();
  portalRenderLevel();
  portalRenderCertificate();
  portalRenderMessages();
  portalRenderProfile();
  portalBindUploads();
  portalRenderInstructor();
  portalRenderAdmin();
});
