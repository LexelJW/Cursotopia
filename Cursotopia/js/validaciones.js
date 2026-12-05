async function subirArchivoLocal(fileInput, tipo) {
  const file = fileInput && fileInput.files ? fileInput.files[0] : null;
  if (!file) return '';
  const formData = new FormData();
  formData.append('archivo', file);
  formData.append('tipo', tipo);
  const response = await fetch('/Cursotopia/api.php?action=subir-archivo', {
    method: 'POST',
    body: formData,
    credentials: 'same-origin'
  });
  const data = await response.json();
  if (!response.ok) throw new Error(data.error || 'No se pudo subir el archivo.');
  if (typeof data.url !== 'string' || !/^\/Cursotopia\/uploads\/[A-Za-z0-9._/-]+$/.test(data.url)
      || data.url.includes('..')) {
    throw new Error('El servidor no devolvió una ruta de archivo válida.');
  }
  return data.url;
}

function validarRegistro(event) {
  event.preventDefault();
  
  const nombre = document.getElementById('reg-name').value.trim();
  const email = document.getElementById('reg-email').value.trim();
  const password = document.getElementById('reg-password').value;
  const role = document.getElementById('reg-role').value;
  const genero = document.getElementById('reg-genero').value;
  const fechaNacimiento = document.getElementById('reg-fecha-nacimiento').value;
  const fotoInput = document.getElementById('reg-foto');
  const fotoFile = document.getElementById('reg-foto-file');
  const errorMsg = document.getElementById('mensaje-error');

  if (!nombre || !email || !password) {
    if (errorMsg) {
      errorMsg.style.color = "red";
      errorMsg.innerText = 'Todos los campos son obligatorios.';
    }
    return false;
  }

  const regexPassword = /^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/;

  if (!regexPassword.test(password)) {
    if (errorMsg) {
      errorMsg.style.color = "red";
      errorMsg.innerText = 'La contraseña debe incluir al menos 8 caracteres, una mayúscula, un número y un carácter especial ($#%...).';
    }
    return false;
  }

  const foto = fotoInput.value.trim();
  const validPhoto = !foto || /^https?:\/\/\S+$/i.test(foto)
    || (/^\/?[A-Za-z0-9._/-]+$/.test(foto) && !foto.includes('..'));
  if (!validPhoto) {
    if (errorMsg) errorMsg.textContent = 'Ingresa una URL http(s) o una ruta relativa válida para el avatar.';
    return false;
  }
  if (fechaNacimiento && (fechaNacimiento > new Date().toISOString().slice(0, 10)
      || !/^\d{4}-\d{2}-\d{2}$/.test(fechaNacimiento))) {
    if (errorMsg) errorMsg.textContent = 'La fecha de nacimiento debe ser válida y no futura.';
    return false;
  }

  if (errorMsg) {
    errorMsg.style.color = 'orange';
    errorMsg.textContent = 'Registrando en el servidor...';
  }

  let cuentaCreada = false;
  (async () => {
    const response = await fetch('/Cursotopia/api.php?action=usuarios', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        nombre,
        email,
        password,
        rol: role,
        genero,
        fecha_nacimiento: fechaNacimiento || null,
        foto: foto || null
      }),
      credentials: 'same-origin'
    });
    const data = await response.json();
    if (!response.ok) throw new Error(data.error || 'Error en el servidor al registrar.');
    cuentaCreada = true;
    if (fotoFile.files.length) {
      const loginResponse = await fetch('/Cursotopia/api.php?action=login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ email, password })
      });
      const loginData = await loginResponse.json();
      if (!loginResponse.ok) throw new Error(loginData.error || 'La cuenta se creó, pero no fue posible iniciar sesión para cargar el avatar.');
      localStorage.setItem('usuario_sesion', JSON.stringify(loginData.usuario));
      const avatar = await subirArchivoLocal(fotoFile, 'avatar');
      const profileResponse = await fetch('/Cursotopia/api.php?action=perfil', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ foto: avatar })
      });
      const profileData = await profileResponse.json();
      if (!profileResponse.ok) throw new Error(profileData.error || 'La cuenta se creó, pero no se pudo guardar el avatar.');
    }
    if (errorMsg) {
      errorMsg.style.color = 'green';
      errorMsg.textContent = fotoFile.files.length
        ? 'Registro y avatar completados correctamente.'
        : 'Registro exitoso. Inicia sesión para continuar.';
    }
    document.getElementById('reg-password').value = '';
    setTimeout(() => {
      window.location.href = fotoFile.files.length
        ? (role === 'teacher' ? 'instructor.html' : 'estudiante.html')
        : 'login.html';
    }, 1000);
  })().catch(error => {
    console.error("Error:", error);
    if (errorMsg) {
      errorMsg.style.color = 'red';
      errorMsg.textContent = cuentaCreada
        ? `${error.message} La cuenta ya está creada; puedes iniciar sesión y cargar el avatar desde Mi Perfil.`
        : (error.message || 'No se pudo conectar con el servidor PHP.');
    }
  });

  return false;
}

function validarLogin(event) {
  event.preventDefault();
  const email = document.getElementById('login-email').value.trim();
  const password = document.getElementById('login-password').value;
  const errorMsg = document.getElementById('mensaje-error-login');

  if (!email || !password) {
    if (errorMsg) {
      errorMsg.style.color = "red";
      errorMsg.innerText = 'Por favor ingresa tu correo y contraseña.';
    } else {
      alert('Por favor ingresa tu correo y contraseña.');
    }
    return false;
  }

  if (errorMsg) {
    errorMsg.style.color = "orange";
    errorMsg.innerText = 'Verificando credenciales en el servidor...';
  }

  fetch('/Cursotopia/api.php?action=login', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json'
    },
    body: JSON.stringify({
      email: email,
      password: password
    }),
    credentials: 'same-origin'
  })
  .then(response => {
    if (!response.ok) {
      return response.json().then(err => { throw new Error(err.error || 'Correo o contraseña incorrectos.'); });
    }
    return response.json();
  })
  .then(data => {
    console.log("Login exitoso:", data);
    
    localStorage.setItem('usuario_sesion', JSON.stringify(data.usuario));
    
    if (errorMsg) {
      errorMsg.style.color = "green";
      errorMsg.innerText = '¡Inicio de sesión exitoso!';
    }

    setTimeout(() => {
      redirigirPorRol(data.usuario.role);
    }, 1000);
  })
  .catch(error => {
    console.error("Error:", error);
    if (errorMsg) {
      errorMsg.style.color = "red";
      errorMsg.innerText = error.message || 'No se pudo conectar con el servidor PHP.';
    } else {
      alert(error.message || 'Error al iniciar sesión.');
    }
  });

  return false;
}

function redirigirPorRol(role) {
  if (role === 'teacher') {
    window.location.href = 'instructor.html';
  } else if (role === 'admin') {
    window.location.href = 'admin.html';
  } else {
    window.location.href = 'estudiante.html';
  }
}

function cerrarSesion() {
  fetch('/Cursotopia/api.php?action=logout', {
    method: 'POST',
    credentials: 'same-origin'
  })
  .catch(error => console.error('No se pudo cerrar la sesión en el servidor:', error))
  .finally(() => {
    localStorage.removeItem('usuario_sesion');
    window.location.href = 'index.html';
  });
}

document.addEventListener('DOMContentLoaded', () => {
  const registerDate = document.getElementById('reg-fecha-nacimiento');
  if (registerDate) registerDate.max = new Date().toISOString().slice(0, 10);
  const registrationAvatar = document.getElementById('reg-foto-file');
  if (registrationAvatar) registrationAvatar.addEventListener('change', () => {
    const message = document.getElementById('mensaje-error');
    if (registrationAvatar.files.length && message) {
      message.style.color = 'var(--text-muted)';
      message.textContent = 'El avatar local se cargará automáticamente al completar el registro e iniciar tu sesión.';
    }
  });
  let usuario = null;
  try {
    usuario = JSON.parse(localStorage.getItem('usuario_sesion'));
  } catch (error) {
    localStorage.removeItem('usuario_sesion');
  }

  document.querySelectorAll('.nav-links').forEach(navLinks => {
    navLinks.replaceChildren();
    const addLink = (href, text) => {
      const link = document.createElement('a');
      link.className = 'nav-link';
      link.href = href;
      link.textContent = text;
      navLinks.appendChild(link);
    };

    if (!usuario) {
      addLink('index.html', 'Catálogo');
      addLink('login.html', 'Iniciar sesión');
      addLink('registro.html', 'Registrarse');
      return;
    }

    const roleOptions = {
      student: [
        ['estudiante.html', 'Mis cursos'],
        ['kardex.html', 'Kardex'],
        ['mensajes.html', 'Mensajes']
      ],
      teacher: [
        ['instructor.html', 'Panel de Instructor'],
        ['mensajes.html', 'Mensajes']
      ],
      admin: [
        ['admin.html', 'Panel Admin']
      ]
    };
    const options = roleOptions[usuario.role];
    if (!options) return;

    const greeting = document.createElement('span');
    greeting.style.color = 'var(--primary)';
    greeting.style.fontWeight = 'bold';
    greeting.textContent = `Hola, ${usuario.name || ''}`;
    navLinks.appendChild(greeting);
    addLink('index.html', 'Catálogo');
    options.forEach(([href, text]) => addLink(href, text));
    addLink('perfil.html', 'Mi Perfil');

    const logout = document.createElement('button');
    logout.className = 'btn btn-outline btn-sm';
    logout.type = 'button';
    logout.textContent = 'Cerrar sesión';
    logout.addEventListener('click', cerrarSesion);
    navLinks.appendChild(logout);
  });
});