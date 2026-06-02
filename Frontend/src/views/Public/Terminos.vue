<template>
  <div class="legal-page">
    <header class="legal-header">
      <div class="legal-header-inner">
        <h1>Términos y Condiciones</h1>
        <p class="legal-updated">Última actualización: {{ ultimaActualizacion }}</p>
      </div>
    </header>

    <main class="legal-content">
      <article class="legal-card">
        <section>
          <h2>1. Aceptación de los términos</h2>
          <p>
            Al utilizar los servicios prestados por <strong>{{ empresa.nombre }}</strong>
            (en adelante, "la Empresa"), incluyendo la atención vía WhatsApp,
            usted acepta de manera expresa los presentes Términos y Condiciones.
            Si no está de acuerdo, le pedimos abstenerse de usar el servicio.
          </p>
        </section>

        <section>
          <h2>2. Descripción del servicio</h2>
          <p>
            La Empresa ofrece atención al cliente, información de productos,
            registro de pedidos y notificaciones a través de canales digitales,
            principalmente WhatsApp Business Platform de Meta. La disponibilidad
            del servicio depende de la operatividad de terceros (Meta, proveedores
            de pago, internet, etc.).
          </p>
        </section>

        <section>
          <h2>3. Uso permitido</h2>
          <p>El usuario se compromete a:</p>
          <ul>
            <li>Proporcionar información veraz al solicitar productos o servicios.</li>
            <li>No utilizar el canal para fines ilícitos, fraudulentos o abusivos.</li>
            <li>Respetar al personal de atención y demás usuarios.</li>
            <li>No automatizar ni hacer scraping del servicio sin autorización.</li>
          </ul>
        </section>

        <section>
          <h2>4. Pedidos y pagos</h2>
          <p>
            En caso de realizar compras, el precio, disponibilidad y plazos de
            entrega serán los confirmados por la Empresa al momento del pedido.
            Los pagos se procesan a través de proveedores externos (por ejemplo,
            Mercado Pago) sujetos a sus propias condiciones.
          </p>
        </section>

        <section>
          <h2>5. Propiedad intelectual</h2>
          <p>
            Los contenidos, marcas, logotipos e imágenes utilizados en la
            comunicación son propiedad de la Empresa o de sus respectivos
            titulares y están protegidos por la legislación aplicable. Queda
            prohibida su reproducción sin autorización previa.
          </p>
        </section>

        <section>
          <h2>6. Limitación de responsabilidad</h2>
          <p>
            La Empresa no será responsable por interrupciones, retrasos o errores
            derivados de fallas de terceros (WhatsApp/Meta, proveedores de pago,
            servicios de internet), caso fortuito o fuerza mayor. Tampoco responde
            por el uso indebido de la cuenta del usuario.
          </p>
        </section>

        <section>
          <h2>7. Protección de datos</h2>
          <p>
            El tratamiento de los datos personales del usuario se rige por el
            <router-link to="/privacidad">Aviso de Privacidad</router-link>,
            el cual forma parte integral de estos Términos.
          </p>
        </section>

        <section>
          <h2>8. Modificaciones</h2>
          <p>
            La Empresa podrá modificar estos Términos en cualquier momento. La
            versión vigente será la publicada en esta página. El uso continuado
            del servicio implica la aceptación de las modificaciones.
          </p>
        </section>

        <section>
          <h2>9. Ley aplicable y jurisdicción</h2>
          <p>
            Estos Términos se rigen por las leyes de los Estados Unidos Mexicanos.
            Para cualquier controversia, las partes se someten a la jurisdicción
            de los tribunales competentes en {{ empresa.jurisdiccion }}, renunciando
            a cualquier otra que pudiera corresponderles.
          </p>
        </section>

        <section>
          <h2>10. Contacto</h2>
          <p>
            Para preguntas sobre estos Términos, escriba a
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
  email: 'contacto@tuempresa.com',
  jurisdiccion: 'Ciudad, Estado, México',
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
