export default {
  path: "/consultor",
  name: "DashbaordConsultor",
  meta: {
    isAdmin: false,
    isConsultor: true,
  },
  component: () => import("../views/consultor/DashboardLayoutConsultor.vue"),
  children: [
    {
      path: "/consultor",
      name: "Graficas",
      component: () => import("../views/Admin/DashboardConsultor.vue"),
      meta: {
        publicName:'Inicio',
        icon: "mdi-view-dashboard",
        isConsultor: true,
      }, // Icono de ejemplo
    },
    {
      path: "/conversaciones",
      name: "conversaciones",
      component: () => import("../views/Admin/Chat/Vista_General.vue"),
      meta: {
        publicName:'Chat',
        icon: "mdi-chat",
        isConsultor: true,
      }, // Icono de ejemplo
    },
    {
      path: "/consultor/configuracion",
      name: "Configuracion Consultor",
      component: () => import("../views/Consultor/configuracion.vue"),
      meta: {
        publicName:'Configuracion',
        icon: "mdi-cog",
        isConsultor: true,
      }, // Icono de ejemplo
    },
  ],
};
