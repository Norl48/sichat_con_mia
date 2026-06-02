<script setup>
import { reactive, ref } from 'vue';
import { required } from '@/Utils/Rules';
import { useRouter } from 'vue-router';
import { showErrorDialogTemprary, showSuccessDialog } from '@/Utils/Dialogs';
import authService from '@/services/authService';
import UserStore from '@/stores/UserStore';
import { useI18n } from 'vue-i18n';

const { t, locale } = useI18n();
const userStore = UserStore();
const router = useRouter();

const loginData = reactive({ email: '', pass: '' });
const form = ref(null);
const showPassword = ref(false);
const loading = ref(false);

const changeTheme = () => {
  userStore.modo = !userStore.modo;
};

const changeLanguage = () => {
  locale.value = locale.value === 'en' ? 'es' : 'en';
  localStorage.setItem('user-locale', locale.value);
};

const login = async () => {
  const { valid } = await form.value.validate();
  if (!valid) return;

  try {
    loading.value = true;
    const response = await authService.login(loginData);
    showSuccessDialog(t('message.loginsuccessfully'));
    localStorage.setItem('access_token', response.data.dataset.token);
    userStore.createUserData(response.data.dataset);

    if (userStore.user.rol === 'ADMIN') {
      router.push('Inicio');
    } else if (userStore.user.rol === 'CONSULTOR') {
      router.push('consultor');
    } else {
      userStore.destroy();
      router.push('login');
    }
  } catch (e) {
    console.log(e);
    showErrorDialogTemprary(e);
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <v-app :theme="userStore.modo ? 'light' : 'dark'" class="sichat-app-shell">
    <v-main class="login-main">
      <div class="login-toolbar">
        <button class="sichat-topbar-iconbtn" type="button" @click="changeLanguage" :aria-label="t('message.changeLanguage')">
          <v-icon>mdi-translate</v-icon>
        </button>
        <button class="sichat-topbar-iconbtn" type="button" @click="changeTheme" :aria-label="t('message.changeTheme')">
          <v-icon>{{ userStore.modo ? 'mdi-weather-night' : 'mdi-white-balance-sunny' }}</v-icon>
        </button>
      </div>

      <div class="login-container">
        <div class="login-card">
          <!-- Panel de marca -->
          <aside class="login-brand-panel">
            <div class="login-brand-orb login-brand-orb--teal" aria-hidden="true"></div>
            <div class="login-brand-orb login-brand-orb--orange" aria-hidden="true"></div>

            <div class="login-brand-content">
              <span class="sichat-brand-pill login-brand-pill">
                <v-icon size="14">mdi-message-processing-outline</v-icon>
                Plataforma de atención
              </span>

              <div class="login-logo-frame">
                <img src="/Sichat_horizontal.png" alt="Sichat" class="login-logo" />
              </div>

              <p class="login-copy">
                Gestiona conversaciones, consultores y campañas desde una interfaz clara, rápida y consistente.
              </p>

              <ul class="login-features">
                <li>
                  <v-icon size="16" color="white">mdi-message-text-outline</v-icon>
                  <span>Chat multi-agente</span>
                </li>
                <li>
                  <v-icon size="16" color="white">mdi-bullhorn-outline</v-icon>
                  <span>Campañas masivas</span>
                </li>
                <li>
                  <v-icon size="16" color="white">mdi-chart-box-outline</v-icon>
                  <span>Reportes en tiempo real</span>
                </li>
              </ul>
            </div>
          </aside>

          <!-- Panel del formulario -->
          <section class="login-form-panel">
            <v-form ref="form" class="login-form" @submit.prevent="login">
              <header class="login-heading">
                <span class="login-eyebrow">Acceso seguro</span>
                <h1 class="login-title">{{ t('message.login') }}</h1>
                <p class="login-subtitle">Ingresa con tu cuenta para administrar tu plataforma.</p>
              </header>

              <v-text-field
                v-model="loginData.email"
                :label="t('message.emailOrUser')"
                prepend-inner-icon="mdi-account-outline"
                variant="outlined"
                color="sibot"
                density="comfortable"
                rounded="lg"
                :rules="required"
                autocomplete="username"
              />

              <v-text-field
                v-model="loginData.pass"
                class="mt-3"
                :label="t('message.password')"
                :type="showPassword ? 'text' : 'password'"
                prepend-inner-icon="mdi-lock-outline"
                variant="outlined"
                color="sibot"
                density="comfortable"
                rounded="lg"
                :rules="required"
                :append-inner-icon="showPassword ? 'mdi-eye' : 'mdi-eye-off'"
                @click:append-inner="showPassword = !showPassword"
                autocomplete="current-password"
              />

              <v-btn
                :loading="loading"
                class="mt-6 sichat-primary-action"
                rounded="lg"
                block
                type="submit"
                size="large"
                elevation="0"
              >
                {{ t('message.login') }}
              </v-btn>

              <p class="login-footnote">
                © {{ new Date().getFullYear() }} Sichat · Plataforma de atención
              </p>
            </v-form>
          </section>
        </div>
      </div>
    </v-main>
  </v-app>
</template>

<style scoped>
.login-main {
  align-items: center;
  display: flex;
  justify-content: center;
  min-height: 100vh;
  padding: var(--space-4);
}

.login-toolbar {
  display: flex;
  gap: var(--space-1);
  position: fixed;
  right: var(--space-4);
  top: var(--space-4);
  z-index: 2;
}

.login-container {
  width: 100%;
  max-width: 1080px;
}

.login-card {
  background: var(--sichat-surface);
  border: 1px solid var(--sichat-border);
  border-radius: var(--radius-xl);
  box-shadow: var(--shadow-xl);
  display: grid;
  grid-template-columns: 1.05fr 1fr;
  min-height: 560px;
  overflow: hidden;
}

@media (max-width: 880px) {
  .login-card {
    grid-template-columns: 1fr;
  }
}

/* ---------- Brand panel ---------- */
.login-brand-panel {
  background: linear-gradient(135deg, var(--sichat-teal-darker) 0%, var(--sichat-teal) 100%);
  color: #fff;
  display: flex;
  align-items: center;
  overflow: hidden;
  padding: var(--space-12) var(--space-10);
  position: relative;
}

.login-brand-orb {
  border-radius: 50%;
  filter: blur(40px);
  opacity: 0.55;
  pointer-events: none;
  position: absolute;
}

.login-brand-orb--orange {
  background: var(--sichat-orange);
  height: 280px;
  right: -60px;
  top: -60px;
  width: 280px;
}

.login-brand-orb--teal {
  background: #5be0cf;
  bottom: -80px;
  height: 320px;
  left: -80px;
  opacity: 0.32;
  width: 320px;
}

.login-brand-content {
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
  position: relative;
  z-index: 1;
  width: 100%;
}

.login-brand-pill {
  background: rgba(255, 255, 255, 0.14) !important;
  border-color: rgba(255, 255, 255, 0.20) !important;
  color: #fff !important;
  width: fit-content;
}

.login-logo-frame {
  width: fit-content;
}

.login-logo {
  filter: brightness(0) invert(1);
  max-width: 300px;
  width: 100%;
}

.login-copy {
  color: rgba(255, 255, 255, 0.86);
  font-size: var(--font-size-md);
  line-height: var(--leading-relaxed);
  margin: 0;
  max-width: 380px;
}

.login-features {
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  list-style: none;
  margin: var(--space-2) 0 0;
  padding: 0;
}

.login-features li {
  align-items: center;
  background: rgba(255, 255, 255, 0.08);
  border: 1px solid rgba(255, 255, 255, 0.14);
  border-radius: var(--radius-md);
  color: rgba(255, 255, 255, 0.92);
  display: flex;
  font-size: var(--font-size-sm);
  font-weight: 600;
  gap: var(--space-2);
  padding: 10px 14px;
  width: fit-content;
}

/* ---------- Form panel ---------- */
.login-form-panel {
  align-items: center;
  display: flex;
  justify-content: center;
  padding: var(--space-10) var(--space-8);
}

.login-form {
  display: flex;
  flex-direction: column;
  width: 100%;
  max-width: 380px;
}

.login-heading {
  margin-bottom: var(--space-6);
}

.login-eyebrow {
  color: var(--sichat-teal);
  display: block;
  font-size: var(--font-size-xs);
  font-weight: 800;
  letter-spacing: 0.10em;
  margin-bottom: var(--space-2);
  text-transform: uppercase;
}

.login-title {
  color: var(--sichat-ink);
  font-size: var(--font-size-3xl);
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: var(--leading-tight);
  margin: 0 0 var(--space-2);
}

.login-subtitle {
  color: var(--sichat-muted);
  font-size: var(--font-size-sm);
  margin: 0;
}

.login-footnote {
  color: var(--sichat-muted);
  font-size: var(--font-size-xs);
  margin: var(--space-6) 0 0;
  text-align: center;
}

@media (max-width: 600px) {
  .login-brand-panel {
    min-height: 280px;
    padding: var(--space-8) var(--space-6);
  }

  .login-form-panel {
    padding: var(--space-8) var(--space-5);
  }

  .login-title {
    font-size: var(--font-size-2xl);
  }
}
</style>
