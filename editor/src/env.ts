import { Compiler, type Definition, type Node } from './compiler';

interface Data {
  page: { root: Node[]; version: string; draft: { root: Node[]; time: string } | null };
  title: string; status: string; publish: boolean; upload: boolean; replaces: boolean; lockedBy: string;
  canvas: string; view: string; back: string; api: string; media: string; nonce: string; locale: string;
  definition: { elements: Definition[]; rules: Record<string, string | string[]>; kinds: Record<string, string>; groups: Record<string, string[]> };
  strings: Record<string, string>;
}
export const data = JSON.parse(document.getElementById('data')!.textContent!) as Data;
export const compiler = new Compiler(data.definition.elements, data.definition.rules);

/** Translates an English text. %s is replaced by the value. */
export const t = (text: string, value = ''): string => (data.strings[text] ?? text).replace('%s', () => value);
/** "font-size" becomes "Font size", then translated. */
export const words = (name: string): string => t(name.charAt(0).toUpperCase() + name.slice(1).replace(/[-_]/g, ' '));

export async function request<T>(url: string, method = 'GET', body?: FormData | object): Promise<T> {
  const json = body !== undefined && !(body instanceof FormData);
  const response = await fetch(url, {
    method, headers: { 'X-WP-Nonce': data.nonce, ...(json ? { 'Content-Type': 'application/json' } : {}) },
    ...(body === undefined ? {} : { body: json ? JSON.stringify(body) : (body as FormData) }),
  });
  const result = await response.json().catch(() => ({}));
  if (!response.ok) throw Object.assign(new Error(result.message ?? response.statusText), { status: response.status });
  return result as T;
}
