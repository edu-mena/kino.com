import { Capacitor } from "@capacitor/core";
import { useEffect, useState, useSyncExternalStore } from "react";

/**
 * `true` dentro da app iOS (Capacitor). Usado onde a App Store impõe regras
 * próprias — "Iniciar sessão com Apple" (4.8) e esconder preços/mudança de
 * plano da subscrição dos restaurantes, pagos fora da app (3.1.1). No SSR é
 * sempre `false` (web): usar só em UI desenhada no cliente.
 */
export function isIosApp(): boolean {
  return Capacitor.getPlatform() === "ios";
}

/** Versão React de `isIosApp` para páginas geradas no servidor: começa
 * `false` (o servidor não sabe se é a app) e só muda depois de montar —
 * sem erro de hidratação. */
export function useIsIosApp(): boolean {
  const [ios, setIos] = useState(false);
  useEffect(() => setIos(isIosApp()), []);
  return ios;
}

/**
 * `true` na app que só tem a parte de cliente — hoje a app Android (Google
 * Play). Lá não há painel do restaurante, login de restaurante, área de
 * sistema nem registo de parceiros, e nada que fale da subscrição dos
 * restaurantes: é um serviço digital pago fora da app, e a política de
 * pagamentos do Google Play proíbe até um link para uma página que leve a
 * esse pagamento. Os restaurantes usam o site. No SSR é sempre `false`.
 */
export function isCustomerOnlyApp(): boolean {
  return Capacitor.getPlatform() === "android";
}

const neverChanges = () => () => {};

/** Versão React de `isCustomerOnlyApp`. Na hidratação usa o valor do
 * servidor (`false`) e corrige logo a seguir; numa página que monta depois
 * (o caso normal, atrás do `AuthGate`) já começa certa, sem piscar o
 * conteúdo de restaurante. */
export function useIsCustomerOnlyApp(): boolean {
  return useSyncExternalStore(neverChanges, isCustomerOnlyApp, () => false);
}

/** Rotas que não existem na app só de cliente: painel do restaurante
 * (incluindo `/admin/entrar`), área de sistema e registo de parceiros. */
export function isRestaurantOrSystemPath(pathname: string): boolean {
  return /^\/(admin|sistema|parceiros)(?:\/|$)/.test(pathname);
}
