function validarRegistro(event) {
  event.preventDefault();
  
  const nombre = document.getElementById('reg-name').value.trim();
  const email = document.getElementById('reg-email').value.trim();
  const password = document.getElementById('reg-password').value;
  const role = document.getElementById('reg-role').value;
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

  if (errorMsg) {
    errorMsg.style.color = "orange";
    errorMsg.innerText = 'Registrando en el servidor...';
  }

  fetch('http://localhost/Cursotopia/api.php?action=usuarios', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json'
    },
    body: JSON.stringify({
      nombre: nombre,
      email: email,
      password: password,
      rol: role
    }),
    credentials: 'same-origin'
  })
  .then(response => {
    if (!response.ok) {
      return response.json().then(err => { throw new Error(err.error || 'Error en el servidor al registrar.'); });
    }
    return response.json();
  })
  .then(data => {
    if (errorMsg) {
      errorMsg.style.color = "green";
      errorMsg.innerText = 'Registro exitoso. Inicia sesión para continuar.';
    }
    document.getElementById('reg-password').value = '';
    setTimeout(() => {
      window.location.href = 'login.html';
    }, 1000);
  })
  .catch(error => {
    console.error("Error:", error);
    if (errorMsg) {
      errorMsg.style.color = "red";
      errorMsg.innerText = error.message || 'No se pudo conectar con el servidor PHP.';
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

  fetch('http://localhost/Cursotopia/api.php?action=login', {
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
  fetch('http://localhost/Cursotopia/api.php?action=logout', {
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
  const navLinks = document.getElementById('nav-dynamic-links');
  if (!navLinks) return;

  const usuario = JSON.parse(localStorage.getItem('usuario_sesion'));

  if (usuario) {
    const panels = {
      student: 'estudiante.html',
      teacher: 'instructor.html',
      admin: 'admin.html'
    };
    const panelUrl = panels[usuario.role];
    if (!panelUrl) return;

    navLinks.innerHTML = '';
    const greeting = document.createElement('span');
    greeting.style.color = 'var(--primary)';
    greeting.style.fontWeight = 'bold';
    greeting.textContent = `Hola, ${usuario.name || ''}`;
    const panel = document.createElement('a');
    panel.className = 'nav-link';
    panel.href = panelUrl;
    panel.textContent = 'Mi Panel';
    navLinks.appendChild(greeting);
    navLinks.appendChild(panel);
    if (usuario.role === 'student') {
      const transcript = document.createElement('a');
      transcript.className = 'nav-link';
      transcript.href = 'kardex.html';
      transcript.textContent = 'Kardex';
      navLinks.appendChild(transcript);
    }
    const logout = document.createElement('button');
    logout.className = 'btn btn-outline btn-sm';
    logout.type = 'button';
    logout.textContent = 'Salir';
    logout.addEventListener('click', cerrarSesion);
    navLinks.appendChild(logout);
  }
});