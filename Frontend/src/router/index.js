import { createRouter, createWebHashHistory } from 'vue-router'
import routerAdmin from './routesAdmin.js'
import routesConsultor from './routesConsultor.js'
import UserStore from '@/stores/UserStore';
import ConsultorService from '@/services/ConsultorService.js';

const router = createRouter({
  history: createWebHashHistory(import.meta.env.BASE_URL),
  routes: [
    {
      path: '/',
      name: 'login',
      component: () => import('../views/Login.vue')
    },
    {
      path: '/c/:slug',
      name: 'public-webchat-dedicated',
      component: () => import('../views/Public/WebChatDedicated.vue'),
      meta: { public: true },
    },
    {
      path: '/privacidad',
      name: 'public-privacidad',
      component: () => import('../views/Public/Privacidad.vue'),
      meta: { public: true },
    },
    {
      path: '/terminos',
      name: 'public-terminos',
      component: () => import('../views/Public/Terminos.vue'),
      meta: { public: true },
    },
    routerAdmin,
    routesConsultor,
  ]
})

router.beforeEach(async (to, from, next) => {
  const userStore = UserStore();

  if (userStore.user.isLogged && userStore.user.rol === 'CONSULTOR') {
    try {
      await ConsultorService.actualizarUltimaConexion({ id: userStore.user.id })
    } catch (e) {
      console.error('Error al actualizar el estado', e)
    }
  }

  // Verifica si el usuario está logueado
  if (to.meta.public) {
    return next();
  }

  if (!userStore.user.isLogged && to.name !== "login") {
    return next({ name: "login" });
  }

  // Si está logueado y trata de ir a la página de login, redirigir según su rol
  if (userStore.user.isLogged && to.name === "login") {
    if (userStore.user.rol === 'ADMIN') {
      return next({ name: "dashboard" });
    } else if (userStore.user.rol === 'CONSULTOR') {
      return next({ name: "DashbaordConsultor" });
    } else {
      userStore.destroy();
      return next({ name: "login" });
    }
  }

  // Verifica los permisos según el rol del usuario
  if (to.meta.isAdmin && userStore.user.rol !== 'ADMIN') {
    return next({ name: "login" }); // Redirigir si no es ADMIN
  }
  if (to.meta.isConsultor && userStore.user.rol !== 'CONSULTOR') {
    return next({ name: "login" }); // Redirigir si no es CONSULTOR
  }

  return next();
});

export default router;
