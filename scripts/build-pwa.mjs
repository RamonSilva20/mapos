// Ícones do aplicativo instalável (PWA) e as cores do manifest.
//
// Uso: npm run build:pwa (parte do npm run build)
//
// O ícone é o logo do DESIGN.md: o quadrado {colors.primary} com a chave
// (Lucide "wrench") em {colors.on-primary}. As cores saem de
// assets/src/tokens.css (tema padrão) e o desenho da chave do lucide-static,
// então trocar a marca nos tokens troca os ícones no próximo build.
//
// Gera em assets/img/pwa/ (commitado; quem instala não precisa de Node):
// - icone.svg, icone-192.png e icone-512.png: quadrado arredondado
//   (purpose "any");
// - icone-maskable-512.png: fundo cheio e a chave dentro da zona segura de
//   80% (purpose "maskable"), para o Android recortar no formato do aparelho;
// - apple-touch-icon.png (180): fundo cheio, o iOS arredonda sozinho;
// - cores.json: cores do manifest e da meta theme-color, lidas pelo PHP
//   (o zip da release não leva assets/src).

import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Resvg } from '@resvg/resvg-js';

const raiz = join(dirname(fileURLToPath(import.meta.url)), '..');
const destino = join(raiz, 'assets', 'img', 'pwa');

/** Primeiro valor de uma variável em tokens.css: o do tema padrão. */
export function lerToken(css, nome) {
  const achado = css.match(new RegExp(`--${nome}:\\s*(#[0-9a-fA-F]{3,8})\\s*;`));
  if (!achado) {
    throw new Error(`assets/src/tokens.css: a variável --${nome} não tem uma cor hexadecimal.`);
  }
  return achado[1].toLowerCase();
}

export function lerCores(css) {
  return {
    primary: lerToken(css, 'mapos-primary'),
    on_primary: lerToken(css, 'mapos-on-primary'),
    canvas_dark: lerToken(css, 'color-canvas-dark'),
  };
}

/** Conteúdo de dentro do <svg> de um ícone do lucide-static. */
function desenhoDoIcone(nome) {
  const svg = readFileSync(join(raiz, 'node_modules', 'lucide-static', 'icons', `${nome}.svg`), 'utf8');
  return svg.slice(svg.indexOf('>', svg.indexOf('<svg')) + 1, svg.lastIndexOf('</svg>')).replace(/\s*\n\s*/g, '').trim();
}

/**
 * SVG do ícone num quadro de 512. $escala é a fração do quadro ocupada pela
 * chave (o ícone Lucide tem 24 de lado); $raio arredonda o fundo.
 */
export function svgDoIcone(cores, desenho, { escala, raio }) {
  const lado = 512;
  const glifo = lado * escala;
  const deslocamento = (lado - glifo) / 2;
  const fator = glifo / 24;

  return (
    `<svg xmlns="http://www.w3.org/2000/svg" width="${lado}" height="${lado}" viewBox="0 0 ${lado} ${lado}">` +
    `<rect width="${lado}" height="${lado}" rx="${raio}" fill="${cores.primary}"/>` +
    `<g transform="translate(${deslocamento} ${deslocamento}) scale(${fator})" fill="none" stroke="${cores.on_primary}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${desenho}</g>` +
    '</svg>'
  );
}

function png(svg, tamanho) {
  return new Resvg(svg, { fitTo: { mode: 'width', value: tamanho } }).render().asPng();
}

function gerar() {
  const cores = lerCores(readFileSync(join(raiz, 'assets', 'src', 'tokens.css'), 'utf8'));
  const chave = desenhoDoIcone('wrench');

  // Mesma proporção do logo da sidebar (chave de 20px num quadrado de 34px,
  // cantos de 8px); no maskable a chave encolhe para caber no círculo seguro.
  const arredondado = svgDoIcone(cores, chave, { escala: 0.56, raio: 120 });
  const cheio = svgDoIcone(cores, chave, { escala: 0.56, raio: 0 });
  const maskable = svgDoIcone(cores, chave, { escala: 0.44, raio: 0 });

  mkdirSync(destino, { recursive: true });
  writeFileSync(join(destino, 'icone.svg'), arredondado + '\n');
  writeFileSync(join(destino, 'icone-192.png'), png(arredondado, 192));
  writeFileSync(join(destino, 'icone-512.png'), png(arredondado, 512));
  writeFileSync(join(destino, 'icone-maskable-512.png'), png(maskable, 512));
  writeFileSync(join(destino, 'apple-touch-icon.png'), png(cheio, 180));
  writeFileSync(
    join(destino, 'cores.json'),
    JSON.stringify({ theme_color: cores.canvas_dark, background_color: cores.canvas_dark }, null, 2) + '\n'
  );
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  gerar();
}
