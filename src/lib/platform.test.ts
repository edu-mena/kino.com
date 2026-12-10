import { describe, expect, it } from "vitest";
import { isRestaurantOrSystemPath } from "./platform";

describe("isRestaurantOrSystemPath", () => {
  it("apanha o painel do restaurante, a área de sistema e o registo de parceiros", () => {
    for (const path of [
      "/admin",
      "/admin/",
      "/admin/entrar",
      "/admin/pedidos",
      "/admin/subscricao",
      "/admin/cardapio-pdf",
      "/sistema",
      "/sistema/entrar",
      "/sistema/subscricoes",
      "/parceiros",
    ]) {
      expect(isRestaurantOrSystemPath(path), path).toBe(true);
    }
  });

  it("deixa passar as páginas de cliente, mesmo com nomes parecidos", () => {
    for (const path of [
      "/",
      "/entrar",
      "/cadastro",
      "/perfil",
      "/pedidos",
      "/restaurantes/abc",
      "/menu/admin",
      "/q/ADMIN1",
      "/administrador",
      "/sistemas",
      "/parceiros-luku",
    ]) {
      expect(isRestaurantOrSystemPath(path), path).toBe(false);
    }
  });
});
