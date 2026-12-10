import { createFileRoute, Link, useNavigate } from "@tanstack/react-router";
import { ArrowLeft } from "lucide-react";
import { useEffect, useState, type SVGProps } from "react";
import { toast } from "sonner";
import authVideo from "@/assets/auth-food.mp4";
import icon from "@/assets/icon.png";
import { Logo } from "@/components/logo";
import { useTranslation } from "@/i18n";
import { ApiError, useAuth } from "@/lib/auth";
import { isAppleSignInAvailable } from "@/lib/apple-identity";
import { useIsCustomerOnlyApp } from "@/lib/platform";
import { consumePostLoginRedirect } from "@/lib/post-login-redirect";

export const Route = createFileRoute("/entrar")({
  head: () => ({
    meta: [
      { title: "Entrar na sua conta — Luku.com" },
      {
        name: "description",
        content: "Inicie sessão no Luku.com com a sua conta Google para continuar a pedir comida.",
      },
      { property: "og:title", content: "Entrar na sua conta — Luku.com" },
      { property: "og:description", content: "Sessão simples e segura com a sua conta Google." },
      { property: "og:image", content: icon },
    ],
  }),
  component: Entrar,
});

function GoogleIcon(props: SVGProps<SVGSVGElement>) {
  return (
    <svg viewBox="0 0 24 24" {...props}>
      <path
        fill="#4285F4"
        d="M23.52 12.27c0-.85-.08-1.67-.22-2.45H12v4.64h6.47a5.54 5.54 0 0 1-2.4 3.63v3h3.87c2.27-2.09 3.58-5.17 3.58-8.82Z"
      />
      <path
        fill="#34A853"
        d="M12 24c3.24 0 5.96-1.07 7.94-2.91l-3.87-3c-1.08.72-2.45 1.15-4.07 1.15-3.13 0-5.78-2.11-6.73-4.96H1.28v3.11A12 12 0 0 0 12 24Z"
      />
      <path
        fill="#FBBC05"
        d="M5.27 14.28A7.2 7.2 0 0 1 4.89 12c0-.79.14-1.56.38-2.28V6.61H1.28A12 12 0 0 0 0 12c0 1.94.47 3.77 1.28 5.39l3.99-3.11Z"
      />
      <path
        fill="#EA4335"
        d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.69 1.28 6.61l3.99 3.11C6.22 6.86 8.87 4.75 12 4.75Z"
      />
    </svg>
  );
}

function AppleIcon({ className }: { className?: string }) {
  return (
    <svg className={className} viewBox="0 0 24 24" fill="currentColor" aria-hidden>
      <path d="M16.37 12.6c-.02-2.2 1.8-3.26 1.88-3.31-1.03-1.5-2.62-1.7-3.18-1.73-1.35-.14-2.64.8-3.33.8-.69 0-1.74-.78-2.87-.76-1.47.02-2.83.86-3.59 2.18-1.53 2.66-.39 6.6 1.1 8.75.73 1.05 1.6 2.24 2.73 2.2 1.1-.05 1.51-.71 2.84-.71 1.32 0 1.7.71 2.86.69 1.18-.02 1.93-1.07 2.65-2.13.84-1.22 1.18-2.4 1.2-2.46-.03-.01-2.3-.88-2.32-3.5zM14.2 6.13c.6-.73 1.01-1.75.9-2.76-.87.04-1.92.58-2.54 1.31-.56.65-1.05 1.68-.92 2.67.97.08 1.96-.49 2.56-1.22z" />
    </svg>
  );
}

function Entrar() {
  const [loading, setLoading] = useState(false);
  // Decidido só depois de hidratar: esta página vem do SSR (onde nunca é
  // iOS) — ler a plataforma durante o render dava HTML diferente entre
  // servidor e cliente dentro da app iOS.
  const [appleAvailable, setAppleAvailable] = useState(false);
  useEffect(() => setAppleAvailable(isAppleSignInAvailable()), []);
  const customerOnlyApp = useIsCustomerOnlyApp();
  const { loginWithGoogle, loginWithApple } = useAuth();
  const navigate = useNavigate();
  const { t } = useTranslation();
  // Volta para onde estava (ex.: a mesa do QR, a meio de um pedido) — ver
  // @/lib/post-login-redirect; sem destino guardado, a página inicial.
  const goAfterLogin = () => {
    const back = consumePostLoginRedirect();
    if (back) void navigate({ href: back });
    else void navigate({ to: "/" });
  };

  const handleAppleAuth = async () => {
    setLoading(true);
    try {
      await loginWithApple();
      toast.success(t("entrar.loggedInToast"));
      goAfterLogin();
    } catch (error) {
      // Cancelar a folha nativa da Apple não é um erro a mostrar.
      const code = (error as { code?: string; message?: string } | null) ?? {};
      const dismissed = /cancel/i.test(`${code.code ?? ""} ${code.message ?? ""}`);
      if (!dismissed) {
        toast.error(error instanceof ApiError ? error.message : t("entrar.errorToast"));
      }
    } finally {
      setLoading(false);
    }
  };

  const handleGoogleAuth = async () => {
    setLoading(true);
    try {
      await loginWithGoogle();
      toast.success(t("entrar.loggedInToast"));
      goAfterLogin();
    } catch (error) {
      // Utilizador fechou o popup (web) ou cancelou o ecrã nativo de
      // sign-in (app) não é bem um "erro" a mostrar — o resto (rede em
      // baixo, Google recusou, etc.) sim. O erro nativo chega como um
      // objeto de erro do bridge Capacitor com `.code` (nem sempre tipado
      // como Error "normal" — daí o `String(...)` em vez de instanceof).
      const dismissed =
        (error instanceof Error && error.message === "google_auth_dismissed") ||
        (error as { code?: string } | null)?.code === "SIGN_IN_CANCELED";
      if (!dismissed) {
        toast.error(error instanceof ApiError ? error.message : t("entrar.errorToast"));
      }
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="relative flex min-h-screen items-center justify-center overflow-hidden px-5 py-12 sm:px-12">
      {/* Vídeo como fundo cheio em qualquer tamanho de ecrã — antes só
          existia num painel lateral (`hidden lg:block`), invisível abaixo
          de lg. */}
      <video
        src={authVideo}
        autoPlay
        loop
        muted
        playsInline
        aria-hidden
        className="absolute inset-0 -z-20 h-full w-full object-cover"
      />
      <div className="absolute inset-0 -z-10 bg-primary/55" />

      <Link
        to="/"
        className="absolute left-5 top-6 inline-flex items-center gap-1 text-sm font-semibold text-white transition-colors hover:text-white/80 sm:left-12 sm:top-8"
      >
        <ArrowLeft className="h-4 w-4" /> {t("entrar.backHome")}
      </Link>

      {/* Card translúcido sobre o vídeo — todo o conteúdo que antes vivia
          direto na página agora fica aqui dentro. */}
      <div className="w-full max-w-sm rounded-[2rem] border border-white/25 bg-card/80 px-6 py-12 shadow-2xl backdrop-blur-xl sm:px-8 sm:py-16">
        <h1 className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-3xl font-extrabold text-primary">
          {t("entrar.titlePrefix")} <Logo className="h-7 w-auto sm:h-8" />
        </h1>
        <p className="mt-2 text-sm text-muted-foreground">{t("entrar.description")}</p>

        <button
          type="button"
          onClick={handleGoogleAuth}
          disabled={loading}
          className="mt-8 flex w-full items-center justify-center gap-3 rounded-xl border border-border bg-background px-5 py-3.5 text-sm font-bold text-foreground transition-colors hover:border-primary disabled:opacity-60"
        >
          <GoogleIcon className="h-5 w-5" />
          {loading ? t("entrar.loggingIn") : t("entrar.continueWithGoogle")}
        </button>

        {/* App Store (4.8): com login Google, a app iOS tem de oferecer
            também "Iniciar sessão com Apple", com o mesmo destaque. Botão
            preto com o logótipo, como pedem as regras de design da Apple. */}
        {appleAvailable && (
          <button
            type="button"
            onClick={handleAppleAuth}
            disabled={loading}
            className="mt-3 flex w-full items-center justify-center gap-3 rounded-xl bg-black px-5 py-3.5 text-sm font-bold text-white transition-opacity hover:opacity-90 disabled:opacity-60"
          >
            <AppleIcon className="h-5 w-5" />
            {loading ? t("entrar.loggingIn") : t("entrar.continueWithApple")}
          </button>
        )}

        <p className="mt-6 text-center text-xs text-muted-foreground">
          {t("entrar.termsNoticeLead")}{" "}
          <Link to="/termos" className="font-semibold text-primary hover:underline">
            {t("entrar.termsLabel")}
          </Link>{" "}
          {t("entrar.termsNoticeAnd")}{" "}
          <Link to="/privacidade" className="font-semibold text-primary hover:underline">
            {t("entrar.privacyLabel")}
          </Link>
          .
        </p>

        <p className="mt-8 text-center text-sm text-muted-foreground">
          {t("entrar.noAccountYet")}{" "}
          <Link to="/cadastro" className="font-bold text-primary">
            {t("entrar.signUp")}
          </Link>
        </p>

        {/* App Android: sem login de restaurante (ver isCustomerOnlyApp). */}
        {!customerOnlyApp && (
          <p className="mt-2 text-center text-sm text-muted-foreground">
            {t("entrar.restaurantOwnerNotice")}{" "}
            <Link to="/admin/entrar" className="font-bold text-primary">
              {t("entrar.restaurantOwnerCta")}
            </Link>
          </p>
        )}
      </div>
    </div>
  );
}
