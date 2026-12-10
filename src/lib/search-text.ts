/** Minúsculas e sem acentos ("Camarão" → "camarao", "Moçambique" →
 * "mocambique"): o cliente escreve muitas vezes sem acentos no telemóvel. */
export function foldSearchText(text: string): string {
  return text
    .normalize("NFD")
    .replace(/\p{Mn}/gu, "")
    .toLowerCase();
}

/** `true` quando algum dos textos contém a pesquisa, ignorando acentos e
 * maiúsculas. Pesquisa vazia (ou só espaços) → `true`, não filtra nada. */
export function matchesSearch(query: string, ...texts: (string | null | undefined)[]): boolean {
  const q = foldSearchText(query.trim());
  if (!q) return true;
  return texts.some((text) => !!text && foldSearchText(text).includes(q));
}
