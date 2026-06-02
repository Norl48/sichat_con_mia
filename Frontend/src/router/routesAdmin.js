export default {
  path: "/dashboard",
  name: "dashboard",
  meta: {
    isAdmin: true,
    isConsultor: false,
  },
  component: () => import("../views/Admin/DashboardLayoutAdmin.vue"),
  children: [
    {
      path: "/Inicio",
      name: "Inicio",
      component: () => import("../views/Admin/DashboardAdmin.vue"),
      meta: {
        icon: "mdi-view-dashboard",
        menuGroup: "panel",
        isAdmin: true,
      },
    },
    {
      path: "/consultores-activos",
      name: "Consultores activos",
      component: () => import("../views/Admin/Dashboards/ConsultoresActivos.vue"),
      meta: {
        icon: "mdi-account-clock",
        menuGroup: "panel",
        isAdmin: true,
      },
    },
    {
      path: "/consultores-conexion",
      name: "Consultores conexión",
      component: () => import("../views/Admin/Dashboards/ConsultoresConexion.vue"),
      meta: {
        icon: "mdi-access-point-network",
        menuGroup: "panel",
        isAdmin: true,
      },
    },
    {
      path: "/consultores",
      name: "Consultores",
      component: () => import("../views/Admin/Consultores.vue"),
      meta: {
        icon: "mdi-account-tie", // Representa roles como consultores
        menuGroup: "equipo",
        isAdmin: true,
      },
    },
    {
      path: "/administradores",
      name: "Administradores",
      component: () => import("../views/Admin/Administradores.vue"),
      meta: {
        icon: "mdi-shield-account", // Representa seguridad y administración
        menuGroup: "equipo",
        isAdmin: true,
      },
    },
    {
      path: "/chat",
      name: "Chat",
      component: () => import("../views/Admin/Chat/Vista_General.vue"),
      meta: {
        icon: "mdi-chat",
        menuGroup: "comunicacion",
        isAdmin: true,
      },
    },
    {
      path: "/campaigns",
      name: "Campañas",
      component: () => import("../views/Admin/Campanas.vue"),
      meta: {
        icon: "mdi-bullhorn",
        menuGroup: "comunicacion",
        isAdmin: true,
      },
    },
    {
      path: "/contactos",
      name: "Contactos",
      component: () => import("../views/Admin/Contactos.vue"),
      meta: { icon: "mdi-card-account-phone", menuGroup: "comunicacion", isAdmin: true },
      children: [
        {
          path: "/grupos",
          name: "Grupos",
          component: () => import("../views/Admin/GruposContactos.vue"),
          meta: {
            icon: "mdi-account-group",
            menuGroup: "comunicacion",
            isAdmin: true,
          },
        },
        {
          path: "/importarContactos",
          name: "Importar contactos",
          component: () => import("../views/Admin/ImportarContactos.vue"),
          meta: {
            icon: "mdi-file-import",
            menuGroup: "comunicacion",
            isAdmin: true,
          },
        },
      ],
    },
    {
      path: "/plantillas",
      name: "Plantillas",
      component: () => import("../views/Admin/Plantillas/Plantillas.vue"),
      meta: {
        icon: "mdi-file-document-outline",
        menuGroup: "comunicacion",
        isAdmin: true,
      },
    },
    {
      path: "/reportes",
      name: "Reportes",
      component: () => import("../views/Admin/Reportes.vue"),
      meta: {
        icon: "mdi-chart-box",
        menuGroup: "panel",
        isAdmin: true,
      },
    },
    {
      path: "/encuestas",
      name: "Encuestas",
      component: () => import("../views/Admin/Encuestas.vue"),
      meta: {
        icon: "mdi-poll",
        menuGroup: "encuestas",
        isAdmin: true,
      },
    },
    {
      path: "/configuracion",
      name: "Configuracion",
      component: () => import("../views/Admin/Configuracion.vue"),
      meta: {
        icon: "mdi-cog",
        menuGroup: "sistema",
        isAdmin: true,
      },
    },
    {
      path: "/admin/webchat-config",
      name: "Web Chat",
      component: () => import("../views/Admin/WebChatConfig.vue"),
      meta: {
        icon: "mdi-web",
        menuGroup: "automatizacion",
        isAdmin: true,
      },
    },
    {
      path: "/admin/flow-builder",
      name: "Flow Maker",
      component: () => import("../views/Admin/FlowBuilder/FlowsList.vue"),
      meta: {
        icon: "mdi-graph-outline",
        title: "Flow Maker",
        menuGroup: "automatizacion",
        isAdmin: true,
      },
    },
    {
      path: "/admin/microsip-documentos",
      name: "Documentos Microsip",
      component: () => import("../views/Admin/MicrosipDocumentos.vue"),
      meta: {
        icon: "mdi-file-document-multiple",
        title: "Documentos Microsip",
        menuGroup: "microsip",
        isAdmin: true,
      },
    },
    {
      path: "/admin/microsip-articulos",
      name: "Imagenes de articulos",
      component: () => import("../views/Admin/MicrosipArticulosImagenes.vue"),
      meta: {
        icon: "mdi-image-multiple",
        title: "Imagenes de articulos",
        menuGroup: "microsip",
        isAdmin: true,
      },
    },
    {
      path: "/admin/microsip-grupos-equipos",
      name: "MicrosipGruposEquipos",
      component: () => import("../views/Admin/MicrosipGruposEquipos.vue"),
      meta: {
        icon: "mdi-folder-account-outline",
        title: "Grupos y Equipos",
        menuGroup: "microsip",
        isAdmin: true,
      },
    },
    {
      path: "/admin/microsip-autorizadores",
      name: "MicrosipAutorizadores",
      component: () => import("../views/Admin/MicrosipAutorizadores.vue"),
      meta: {
        icon: "mdi-shield-account-outline",
        title: "Usuarios Autorizadores",
        menuGroup: "microsip",
        isAdmin: true,
      },
    },
    {
      path: "/admin/microsip-bitacora-autorizaciones",
      name: "MicrosipBitacoraAutorizaciones",
      component: () => import("../views/Admin/MicrosipBitacoraAutorizaciones.vue"),
      meta: {
        icon: "mdi-clipboard-text-clock-outline",
        title: "Bitácora Autorizaciones",
        menuGroup: "microsip",
        isAdmin: true,
      },
    },
    {
      path: "/admin/flow-builder/:id/editor",
      name: "admin-flow-builder-editor",
      component: () => import("../views/Admin/FlowBuilder/FlowEditor.vue"),
      meta: {
        icon: "mdi-graph-outline",
        title: "Editor de flujo",
        isAdmin: true,
        hidden: true,
      },
    },
    // {
    //   path: '/sendCampaign',
    //   name: 'sendCampaign',
    //   component: () => import('../components/General/SendCampaign.vue')
    // },
  ],
};
