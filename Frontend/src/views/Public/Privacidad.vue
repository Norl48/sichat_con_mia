<template>
  <div class="legal-page">
    <header class="legal-header">
      <div class="legal-header-inner">
        <h1>Aviso de Privacidad</h1>
        <p class="legal-updated">Última actualización: {{ ultimaActualizacion }}</p>
      </div>
    </header>

    <main class="legal-content">
      <article class="legal-card">
        <section>
          <h2>1. Identidad del responsable</h2>
          <p>
            <strong>{{ empresa.nombre }}</strong> (en adelante, "la Empresa"),
            con domicilio en {{ empresa.domicilio }}, es el responsable del uso
            y protección de sus datos personales conforme a la Ley Federal de
            Protección de Datos Personales en Posesión de los Particulares
            (LFPDPPP) de los Estados Unidos Mexicanos.
          </p>
        </section>

        <section>
          <h2>2. Datos personales que recabamos</h2>
          <p>Para las finalidades señaladas en el presente aviso, podemos recabar:</p>
          <ul>
            <li>Nombre completo</li>
            <li>Número de teléfono / WhatsApp</li>
            <li>Correo electrónico</li>
            <li>Dirección de entrega o facturación (cuando aplique)</li>
            <li>Historial de conversaciones y pedidos</li>
          </ul>
        </section>

        <section>
          <h2>3. Finalidad del tratamiento</h2>
          <p>Sus datos personales serán utilizados para:</p>
          <ul>
            <li>Atender solicitudes, dudas o quejas a través de WhatsApp y otros canales.</li>
            <li>Brindar soporte, dar seguimiento a pedidos y enviar notificaciones del servicio.</li>
            <li>Mejorar la experiencia de atención mediante análisis de conversaciones.</li>
            <li>Cumplir obligaciones contractuales, fiscales y legales aplicables.</li>
          </ul>
        </section>

        <section>
          <h2>4. Transferencia de datos</h2>
          <p>
            La comunicación con usted se realiza a través de plataformas de terceros,
            principalmente <strong>WhatsApp Business Platform</strong> (Meta Platforms, Inc.),
            así como proveedores de procesamiento de pagos y servicios en la nube
            necesarios para operar. Estos terceros tratan sus datos conforme a sus
            propias políticas de privacidad. No vendemos sus datos personales.
          </p>
        </section>

        <section>
          <h2>5. Derechos ARCO</h2>
          <p>
            Usted tiene derecho a <strong>Acceder, Rectificar, Cancelar u Oponerse</strong>
            (derechos ARCO) al tratamiento de sus datos personales, así como a revocar
            su consentimiento. Para ejercer estos derechos, envíe una solicitud al
            correo <a :href="`mailto:${empresa.email}`">{{ empresa.email }}</a>
            indicando su nombre completo, el derecho que desea ejercer y una
            identificación oficial.
          </p>
        </section>

        <section>
          <h2>6. Conservación de datos</h2>
          <p>
            Conservamos sus datos personales durante el tiempo necesario para cumplir
            las finalidades aquí descritas y las obligaciones legales aplicables.
            Posteriormente, se procede a su eliminación segura.
          </p>
        </section>

        <section>
          <h2>7. Cambios al aviso</h2>
          <p>
            Cualquier modificación a este aviso de privacidad será publicada en esta
            misma página. Le recomendamos revisarlo periódicamente.
          </p>
        </section>

        <section>
          <h2>8. Contacto</h2>
          <p>
            Para cualquier duda sobre este aviso o el tratamiento de sus datos,
            contáctenos en
            <a :href="`mailto:${empresa.email}`">{{ empresa.email }}</a>.
          </p>
        </section>
      </article>

      <p class="legal-footer-note">
        © {{ anioActual }} {{ empresa.nombre }}. Todos los derechos reservados.
      </p>
    </main>
  </div>
</template>

<script setup>
import { computed } from 'vue'

// ┌──────────────────────────────────────────────────────────────────────┐
// │ EDITA AQUÍ los datos de tu empresa.                                  │
// │ Después corre `npm run build` y vuelve a publicar el dist/.          │
// └──────────────────────────────────────────────────────────────────────┘
const empresa = {
  nombre: 'Nombre de la Empresa, S.A. de C.V.',
  domicilio: 'Ciudad, Estado, México',
  email: 'contacto@tuempresa.com',
}

const ultimaActualizacion = '28 de mayo de 2026'
const anioActual = computed(() => new Date().getFullYear())
</script>

<style scoped>
.legal-page {
  background: var(--sichat-surface-alt);
  color: var(--sichat-ink);
  min-height: 100vh;
  font-family: var(--font-sans);
}

.legal-header {
  background:
    radial-gradient(circle at 0% 0%, rgba(18, 139, 126, 0.12), transparent 32rem),
    radial-gradient(circle at 100% 100%, rgba(255, 127, 34, 0.08), transparent 32rem),
    var(--sichat-surface);
  border-bottom: 1px solid var(--sichat-border);
}

.legal-header-inner {
  margin: 0 auto;
  max-width: 860px;
  padding: var(--space-12) var(--space-6) var(--space-8);
}

.legal-header h1 {
  color: var(--sichat-ink);
  font-size: clamp(1.8rem, 3vw, 2.4rem);
  font-weight: 800;
  letter-spacing: -0.02em;
  margin: 0;
}

.legal-updated {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
  margin: var(--space-2) 0 0;
}

.legal-content {
  margin: 0 auto;
  max-width: 860px;
  padding: var(--space-8) var(--space-6) var(--space-12);
}

.legal-card {
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-lg);
  box-shadow: var(--shadow-sm);
  padding: var(--space-8);
}

.legal-card section + section {
  margin-top: var(--space-6);
}

.legal-card h2 {
  color: var(--sichat-ink);
  font-size: var(--font-size-lg);
  font-weight: 800;
  letter-spacing: -0.01em;
  margin: 0 0 var(--space-2);
}

.legal-card p,
.legal-card li {
  color: var(--sichat-ink-soft);
  font-size: var(--font-size-base);
  line-height: var(--leading-relaxed);
}

.legal-card p {
  margin: 0 0 var(--space-2);
}

.legal-card ul {
  margin: var(--space-2) 0 0;
  padding-left: var(--space-5);
}

.legal-card a {
  color: var(--sichat-teal-dark);
  font-weight: 600;
  text-decoration: none;
}

.legal-card a:hover {
  text-decoration: underline;
}

.legal-footer-note {
  color: var(--sichat-muted);
  font-size: var(--font-size-xs);
  margin: var(--space-6) 0 0;
  text-align: center;
}

@media (max-width: 700px) {
  .legal-header-inner {
    padding: var(--space-8) var(--space-4) var(--space-6);
  }
  .legal-content {
    padding: var(--space-6) var(--space-4) var(--space-8);
  }
  .legal-card {
    padding: var(--space-5);
  }
}
</style>
