<?php

declare(strict_types=1);

/**
 * Ilustrações vetoriais originais (SVG inline, escaláveis, aria-hidden="true")
 * alinhadas às paletas oficiais de cada estação:
 * - Natal: Vermelho, Preto e Branco
 * - Páscoa: Azul, Branco e detalhes Laranjas
 * - Halloween: Preto, Laranja e Dourado
 */

function getSeasonalInlineSvg(string $kind, string $uniqueSuffix = ''): string
{
    $uid = preg_replace('/[^a-zA-Z0-9_-]/', '', $uniqueSuffix) ?: '0';

    return match ($kind) {
        // NATAL (Vermelho, Preto e Branco): Gorro sofisticado
        'santa-hat' => <<<SVG
<svg class="season-svg season-svg-hat" viewBox="0 0 80 64" width="54" height="44" aria-hidden="true" focusable="false">
  <defs>
    <linearGradient id="hm-hat-grad-{$uid}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#B82133"/>
      <stop offset="100%" stop-color="#7A121F"/>
    </linearGradient>
  </defs>
  <path d="M16 42 C18 18, 42 8, 62 18 C54 24, 52 33, 55 42 Z" fill="url(#hm-hat-grad-{$uid})" stroke="#161316" stroke-width="1.5"/>
  <path d="M56 16 C64 16, 68 23, 66 28" fill="none" stroke="#9E1B2B" stroke-width="4" stroke-linecap="round"/>
  <circle cx="67" cy="29" r="6.5" fill="#FFFFFF" stroke="#161316" stroke-width="1.2"/>
  <rect x="11" y="39" width="49" height="12" rx="6" fill="#FFFFFF" stroke="#161316" stroke-width="1.3"/>
  <path d="M20 45 H49" stroke="#161316" stroke-width="1.2" stroke-linecap="round" opacity="0.25"/>
</svg>
SVG,

        // NATAL: Laço vermelho & preto com brilho branco
        'christmas-bow' => <<<SVG
<svg class="season-svg season-svg-bow" viewBox="0 0 64 56" width="44" height="39" aria-hidden="true" focusable="false">
  <path d="M32 24 C20 10, 8 14, 12 25 C15 32, 26 29, 32 25 Z" fill="#9E1B2B" stroke="#161316" stroke-width="1.3"/>
  <path d="M32 24 C44 10, 56 14, 52 25 C49 32, 38 29, 32 25 Z" fill="#9E1B2B" stroke="#161316" stroke-width="1.3"/>
  <path d="M28 27 L20 46 L27 42 L31 28 Z" fill="#7A121F" stroke="#161316" stroke-width="1"/>
  <path d="M36 27 L44 46 L37 42 L33 28 Z" fill="#7A121F" stroke="#161316" stroke-width="1"/>
  <circle cx="32" cy="25" r="4.5" fill="#161316" stroke="#FFFFFF" stroke-width="1.2"/>
  <path d="M48 8 L49.6 12 L53.5 13.5 L49.6 15 L48 19 L46.4 15 L42.5 13.5 L46.4 12 Z" fill="#FFFFFF" stroke="#161316" stroke-width="0.9"/>
</svg>
SVG,

        // NATAL: Floco de neve geométrico
        'snowflake' => <<<SVG
<svg class="season-svg season-svg-flake" viewBox="0 0 32 32" width="22" height="22" aria-hidden="true" focusable="false">
  <g stroke="currentColor" stroke-width="1.6" stroke-linecap="round" fill="none">
    <path d="M16 3 V29 M4.7 9.5 L27.3 22.5 M27.3 9.5 L4.7 22.5"/>
    <path d="M13 6 L16 9 L19 6 M13 26 L16 23 L19 26"/>
    <path d="M6.5 13.5 L9.5 12.2 L8.3 9 M25.5 18.5 L22.5 19.8 L23.7 23"/>
    <path d="M25.5 13.5 L22.5 12.2 L23.7 9 M6.5 18.5 L9.5 19.8 L8.3 23"/>
  </g>
</svg>
SVG,

        // PÁSCOA (Azul, Branco e Detalhes Laranjas): Ovo decorado
        'easter-egg' => <<<SVG
<svg class="season-svg season-svg-egg" viewBox="0 0 56 68" width="40" height="48" aria-hidden="true" focusable="false">
  <defs>
    <linearGradient id="hm-egg-grad-{$uid}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#FFFFFF"/>
      <stop offset="100%" stop-color="#DCE9F8"/>
    </linearGradient>
  </defs>
  <path d="M28 6 C17 6, 8 24, 8 40 C8 54, 17 62, 28 62 C39 62, 48 54, 48 40 C48 24, 39 6, 28 6 Z" fill="url(#hm-egg-grad-{$uid})" stroke="#2F649C" stroke-width="1.6"/>
  <path d="M11 33 Q19 27, 28 33 T45 33" fill="none" stroke="#E07A38" stroke-width="2.2" stroke-linecap="round"/>
  <path d="M10 43 H46" stroke="#2F649C" stroke-width="2" stroke-dasharray="3 4" stroke-linecap="round"/>
  <circle cx="20" cy="22" r="2.2" fill="#2F649C" opacity="0.75"/>
  <circle cx="28" cy="20" r="2.4" fill="#E07A38"/>
  <circle cx="36" cy="22" r="2.2" fill="#2F649C" opacity="0.75"/>
</svg>
SVG,

        // PÁSCOA: Cenoura laranja com folhas azul-petróleo
        'easter-carrot' => <<<SVG
<svg class="season-svg season-svg-carrot" viewBox="0 0 56 64" width="40" height="45" aria-hidden="true" focusable="false">
  <path d="M28 19 C25 10, 19 8, 22 18 M28 19 C28 8, 32 7, 30 18 M29 19 C35 10, 40 13, 33 19" fill="none" stroke="#2F649C" stroke-width="2.2" stroke-linecap="round"/>
  <path d="M19 22 C19 18, 37 18, 37 22 L30 55 C29 58, 27 58, 26 55 Z" fill="#E07A38" stroke="#A8521A" stroke-width="1.4"/>
  <path d="M23 28 H31 M25 36 H32 M26 44 H30" stroke="#FFFFFF" stroke-width="1.7" stroke-linecap="round" opacity="0.85"/>
</svg>
SVG,

        // PÁSCOA: Coelhinho branco/azul com laço laranja e orelha articulada
        'easter-bunny' => <<<SVG
<svg class="season-svg season-svg-bunny" viewBox="0 0 120 76" width="96" height="60" aria-hidden="true" focusable="false">
  <ellipse cx="48" cy="48" rx="25" ry="15" fill="#FFFFFF" stroke="#2F649C" stroke-width="1.8"/>
  <circle cx="21" cy="47" r="7" fill="#FFFFFF" stroke="#2F649C" stroke-width="1.6"/>
  <circle cx="77" cy="34" r="12" fill="#FFFFFF" stroke="#2F649C" stroke-width="1.8"/>
  <g class="bunny-ear-group">
    <ellipse cx="73" cy="17" rx="4.2" ry="13" transform="rotate(-14 73 17)" fill="#FFFFFF" stroke="#2F649C" stroke-width="1.6"/>
    <ellipse cx="83" cy="17" rx="4.2" ry="12" transform="rotate(8 83 17)" fill="#DCE9F8" stroke="#2F649C" stroke-width="1.6"/>
  </g>
  <circle cx="82" cy="32" r="1.9" fill="#1B2A41"/>
  <circle cx="88.5" cy="35" r="2.2" fill="#E07A38"/>
  <path d="M67 45 Q77 49 85 44" fill="none" stroke="#E07A38" stroke-width="2.4" stroke-linecap="round"/>
  <path d="M62 58 L76 62 M34 59 L25 63" stroke="#2F649C" stroke-width="2.4" stroke-linecap="round"/>
</svg>
SVG,

        // PÁSCOA: Pétala leve azul/laranja
        'easter-petal' => <<<SVG
<svg class="season-svg season-svg-petal" viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false">
  <path d="M12 2 C17 6, 20 13, 12 21 C4 13, 7 6, 12 2 Z" fill="currentColor" opacity="0.72"/>
</svg>
SVG,

        // HALLOWEEN (Preto, Laranja e Dourado): Abóbora editorial
        'pumpkin' => <<<SVG
<svg class="season-svg season-svg-pumpkin" viewBox="0 0 64 58" width="46" height="42" aria-hidden="true" focusable="false">
  <path d="M32 16 C32 10, 36 7, 39 9" fill="none" stroke="#D4AF37" stroke-width="3" stroke-linecap="round"/>
  <ellipse cx="22" cy="35" rx="11" ry="16" fill="#B84F18" stroke="#D4AF37" stroke-width="1.1"/>
  <ellipse cx="42" cy="35" rx="11" ry="16" fill="#B84F18" stroke="#D4AF37" stroke-width="1.1"/>
  <ellipse cx="32" cy="35" rx="11" ry="17" fill="#D96B27" stroke="#D4AF37" stroke-width="1.2"/>
  <path d="M23 31 L27 28 L28 32 Z M41 31 L37 28 L36 32 Z" fill="#140F17"/>
  <path d="M24 39 Q32 45, 40 39" fill="none" stroke="#140F17" stroke-width="2.2" stroke-linecap="round"/>
</svg>
SVG,

        // HALLOWEEN: Morcego elegante com asas articuladas (.bat-wing-l / .bat-wing-r)
        'bat' => <<<SVG
<svg class="season-svg season-svg-bat" viewBox="0 0 84 44" width="54" height="28" aria-hidden="true" focusable="false">
  <g class="bat-wing-l">
    <path d="M40 18 C34 8, 20 7, 6 15 C13 19, 17 25, 15 31 C23 26, 31 26, 36 30 L40 25 Z" fill="#1E1722" stroke="#D4AF37" stroke-width="1.2"/>
  </g>
  <g class="bat-wing-r">
    <path d="M44 18 C50 8, 64 7, 78 15 C71 19, 67 25, 69 31 C61 26, 53 26, 48 30 L44 25 Z" fill="#1E1722" stroke="#D4AF37" stroke-width="1.2"/>
  </g>
  <ellipse cx="42" cy="21" rx="4.2" ry="6.2" fill="#161119" stroke="#D96B27" stroke-width="1.1"/>
  <path d="M39 16 L38 11 L41 14 M45 16 L46 11 L43 14" fill="#161119" stroke="#D4AF37" stroke-width="0.9"/>
</svg>
SVG,

        // HALLOWEEN: Partícula dourada/âmbar sutil
        'gold-mote' => <<<SVG
<svg class="season-svg season-svg-mote" viewBox="0 0 20 20" width="12" height="12" aria-hidden="true" focusable="false">
  <path d="M10 1 L11.8 8.2 L19 10 L11.8 11.8 L10 19 L8.2 11.8 L1 10 L8.2 8.2 Z" fill="currentColor"/>
</svg>
SVG,

        // HALLOWEEN: Lua crescente e estrelas douradas para ambientação do Hero
        'halloween-crest' => <<<SVG
<svg class="season-svg season-svg-crest" viewBox="0 0 120 90" width="110" height="82" aria-hidden="true" focusable="false">
  <path d="M52 14 C33 17, 22 36, 28 54 C34 71, 53 80, 71 74 C56 73, 44 61, 43 45 C42 30, 46 20, 52 14 Z" fill="#D4AF37" opacity="0.85"/>
  <path d="M84 18 L86 24 L92 26 L86 28 L84 34 L82 28 L76 26 L82 24 Z" fill="#D96B27"/>
  <path d="M100 44 L101.4 48 L105.5 49.4 L101.4 50.8 L100 55 L98.6 50.8 L94.5 49.4 L98.6 48 Z" fill="#D4AF37"/>
</svg>
SVG,

        // NATAL: Estrela e ramo sutil para ambientação
        'christmas-crest' => <<<SVG
<svg class="season-svg season-svg-crest" viewBox="0 0 120 90" width="110" height="82" aria-hidden="true" focusable="false">
  <path d="M60 12 L64 26 L78 30 L64 34 L60 48 L56 34 L42 30 L56 26 Z" fill="#C9A25E"/>
  <path d="M30 58 Q60 44 90 58" fill="none" stroke="#1B4332" stroke-width="2" stroke-linecap="round"/>
  <circle cx="48" cy="52" r="3" fill="#9E1B2B"/>
  <circle cx="60" cy="49" r="3.4" fill="#9E1B2B"/>
  <circle cx="72" cy="52" r="3" fill="#9E1B2B"/>
</svg>
SVG,

        // NATAL: Árvore de Natal realista e detalhada em camadas para o lado esquerdo da Hero
        'christmas-tree' => <<<SVG
<svg class="season-svg season-svg-tree" viewBox="0 0 320 460" width="320" height="460" aria-hidden="true" focusable="false">
  <defs>
    <radialGradient id="hm-tree-ambient-{$uid}" cx="48%" cy="46%" r="50%">
      <stop offset="0%" stop-color="#C9A25E" stop-opacity="0.28"/>
      <stop offset="55%" stop-color="#1B4332" stop-opacity="0.10"/>
      <stop offset="100%" stop-color="#1B4332" stop-opacity="0"/>
    </radialGradient>
    <linearGradient id="hm-pine-deep-{$uid}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#1F4D39"/>
      <stop offset="55%" stop-color="#143527"/>
      <stop offset="100%" stop-color="#0B1F16"/>
    </linearGradient>
    <linearGradient id="hm-pine-mid-{$uid}" x1="15%" y1="0%" x2="85%" y2="100%">
      <stop offset="0%" stop-color="#2B664C"/>
      <stop offset="60%" stop-color="#194230"/>
      <stop offset="100%" stop-color="#0E271C"/>
    </linearGradient>
    <linearGradient id="hm-pine-light-{$uid}" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#35795B"/>
      <stop offset="100%" stop-color="#1B4332"/>
    </linearGradient>
    <linearGradient id="hm-trunk-{$uid}" x1="0%" y1="0%" x2="100%" y2="0%">
      <stop offset="0%" stop-color="#2D1A11"/>
      <stop offset="45%" stop-color="#4E3021"/>
      <stop offset="100%" stop-color="#23130B"/>
    </linearGradient>
    <radialGradient id="hm-ball-red-{$uid}" cx="35%" cy="30%" r="68%">
      <stop offset="0%" stop-color="#E04356"/>
      <stop offset="45%" stop-color="#9E1B2B"/>
      <stop offset="100%" stop-color="#4F0912"/>
    </radialGradient>
    <radialGradient id="hm-ball-gold-{$uid}" cx="35%" cy="30%" r="68%">
      <stop offset="0%" stop-color="#FFF0C2"/>
      <stop offset="45%" stop-color="#C9A25E"/>
      <stop offset="100%" stop-color="#7D5C25"/>
    </radialGradient>
    <radialGradient id="hm-light-glow-{$uid}" cx="50%" cy="50%" r="50%">
      <stop offset="0%" stop-color="#FFF7DA" stop-opacity="1"/>
      <stop offset="45%" stop-color="#F2C879" stop-opacity="0.65"/>
      <stop offset="100%" stop-color="#F2C879" stop-opacity="0"/>
    </radialGradient>
    <radialGradient id="hm-star-glow-{$uid}" cx="50%" cy="50%" r="50%">
      <stop offset="0%" stop-color="#FFF3C4" stop-opacity="0.85"/>
      <stop offset="100%" stop-color="#C9A25E" stop-opacity="0"/>
    </radialGradient>
  </defs>

  <!-- Brilho atmosférico e sombra no chão -->
  <ellipse cx="160" cy="230" rx="146" ry="190" fill="url(#hm-tree-ambient-{$uid})"/>
  <ellipse cx="160" cy="434" rx="78" ry="11" fill="#161316" opacity="0.24"/>

  <!-- Tronco texturizado e vaso elegante preto e dourado -->
  <rect x="145" y="366" width="30" height="32" fill="url(#hm-trunk-{$uid})"/>
  <path d="M114 394 H206 L195 432 H125 Z" fill="#161316" stroke="#C9A25E" stroke-width="1.6"/>
  <path d="M118 403 H202" stroke="#C9A25E" stroke-width="1.4" opacity="0.85"/>
  <path d="M110 392 H210" stroke="#2D262B" stroke-width="5" stroke-linecap="round"/>

  <!-- Camada 5 (base): galhos orgânicos com pontas irregulares e sombra -->
  <path d="M160 238 C126 276, 72 322, 26 356 Q50 364 68 355 Q86 370 112 363 Q138 377 160 370 Q182 377 208 363 Q234 370 252 355 Q270 364 294 356 C248 322, 194 276, 160 238 Z" fill="url(#hm-pine-deep-{$uid})"/>
  <path d="M160 236 C132 272, 86 314, 44 344 Q72 350 94 342 Q122 356 160 350 Q198 356 226 342 Q248 350 276 344 C234 314, 188 272, 160 236 Z" fill="url(#hm-pine-mid-{$uid})" opacity="0.9"/>

  <!-- Camada 4 -->
  <path d="M160 184 C130 222, 84 266, 44 298 Q68 306 86 297 Q110 312 134 304 Q160 316 186 304 Q210 312 234 297 Q252 306 276 298 C236 266, 190 222, 160 184 Z" fill="url(#hm-pine-deep-{$uid})"/>
  <path d="M160 182 C136 218, 96 258, 60 286 Q88 292 114 285 Q138 296 160 290 Q182 296 206 285 Q232 292 260 286 C224 258, 184 218, 160 182 Z" fill="url(#hm-pine-mid-{$uid})"/>

  <!-- Camada 3 -->
  <path d="M160 134 C134 168, 98 210, 64 240 Q88 248 106 239 Q132 252 160 245 Q188 252 214 239 Q232 248 256 240 C222 210, 186 168, 160 134 Z" fill="url(#hm-pine-deep-{$uid})"/>
  <path d="M160 132 C138 164, 108 202, 78 228 Q106 234 130 227 Q160 238 190 227 Q214 234 242 228 C212 202, 182 164, 160 132 Z" fill="url(#hm-pine-light-{$uid})" opacity="0.92"/>

  <!-- Camada 2 -->
  <path d="M160 88 C138 118, 110 156, 84 184 Q108 192 126 183 Q160 196 194 183 Q212 192 236 184 C210 156, 182 118, 160 88 Z" fill="url(#hm-pine-deep-{$uid})"/>
  <path d="M160 86 C142 114, 118 148, 96 174 Q126 182 160 176 Q194 182 224 174 C202 148, 178 114, 160 86 Z" fill="url(#hm-pine-light-{$uid})"/>

  <!-- Camada 1 (topo) -->
  <path d="M160 44 C144 74, 124 106, 106 132 Q132 142 160 136 Q188 142 214 132 C196 106, 176 74, 160 44 Z" fill="url(#hm-pine-light-{$uid})"/>

  <!-- Toque sutil de neve nas pontas dos galhos -->
  <g fill="#FFFFFF" opacity="0.22">
    <path d="M108 131 Q124 139 140 135 Q122 142 106 135 Z"/>
    <path d="M86 183 Q108 191 128 185 Q106 194 84 186 Z"/>
    <path d="M196 184 Q216 190 234 184 Q216 194 192 187 Z"/>
    <path d="M66 239 Q92 248 114 241 Q90 251 64 242 Z"/>
    <path d="M210 240 Q232 247 254 240 Q232 250 206 243 Z"/>
    <path d="M46 297 Q78 306 102 299 Q76 310 44 300 Z"/>
    <path d="M222 299 Q248 306 274 298 Q248 309 218 302 Z"/>
  </g>

  <!-- Fios de luzes quentes e guirlanda dourada -->
  <g fill="none" stroke="#C9A25E" stroke-linecap="round" opacity="0.82">
    <path d="M124 114 Q160 132 196 114" stroke-width="1.6"/>
    <path d="M104 166 Q160 192 216 166" stroke-width="1.8"/>
    <path d="M84 224 Q160 256 236 224" stroke-width="1.9"/>
    <path d="M64 284 Q160 322 256 284" stroke-width="2"/>
    <path d="M48 344 Q160 384 272 344" stroke-width="2.1"/>
  </g>

  <!-- Luzinhas com halo quente -->
  <g class="tree-twinkle-a">
    <circle cx="136" cy="121" r="7" fill="url(#hm-light-glow-{$uid})"/><circle cx="136" cy="121" r="2.1" fill="#FFF9E6"/>
    <circle cx="186" cy="118" r="7" fill="url(#hm-light-glow-{$uid})"/><circle cx="186" cy="118" r="2.1" fill="#FFF9E6"/>
    <circle cx="118" cy="175" r="7.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="118" cy="175" r="2.2" fill="#FFF9E6"/>
    <circle cx="170" cy="180" r="7.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="170" cy="180" r="2.2" fill="#FFF9E6"/>
    <circle cx="100" cy="234" r="8" fill="url(#hm-light-glow-{$uid})"/><circle cx="100" cy="234" r="2.4" fill="#FFF9E6"/>
    <circle cx="212" cy="235" r="8" fill="url(#hm-light-glow-{$uid})"/><circle cx="212" cy="235" r="2.4" fill="#FFF9E6"/>
    <circle cx="88" cy="296" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="88" cy="296" r="2.5" fill="#FFF9E6"/>
    <circle cx="186" cy="304" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="186" cy="304" r="2.5" fill="#FFF9E6"/>
    <circle cx="70" cy="352" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="70" cy="352" r="2.5" fill="#FFF9E6"/>
    <circle cx="242" cy="354" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="242" cy="354" r="2.5" fill="#FFF9E6"/>
  </g>
  <g class="tree-twinkle-b">
    <circle cx="160" cy="126" r="7" fill="url(#hm-light-glow-{$uid})"/><circle cx="160" cy="126" r="2.1" fill="#FFF9E6"/>
    <circle cx="144" cy="178" r="7.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="144" cy="178" r="2.2" fill="#FFF9E6"/>
    <circle cx="200" cy="174" r="7.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="200" cy="174" r="2.2" fill="#FFF9E6"/>
    <circle cx="154" cy="242" r="8" fill="url(#hm-light-glow-{$uid})"/><circle cx="154" cy="242" r="2.4" fill="#FFF9E6"/>
    <circle cx="136" cy="302" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="136" cy="302" r="2.5" fill="#FFF9E6"/>
    <circle cx="232" cy="294" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="232" cy="294" r="2.5" fill="#FFF9E6"/>
    <circle cx="122" cy="360" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="122" cy="360" r="2.5" fill="#FFF9E6"/>
    <circle cx="196" cy="361" r="8.5" fill="url(#hm-light-glow-{$uid})"/><circle cx="196" cy="361" r="2.5" fill="#FFF9E6"/>
  </g>

  <!-- Esferas 3D com argola e reflexo especular -->
  <g>
    <rect x="148" y="96" width="4" height="3" fill="#C9A25E"/><circle cx="150" cy="105" r="6.5" fill="url(#hm-ball-red-{$uid})"/><path d="M146.5 102.5 A3 3 0 0 1 150 100.5" fill="none" stroke="#FFFFFF" stroke-width="1.2" stroke-linecap="round" opacity="0.75"/>
    <rect x="174" y="142" width="4" height="3" fill="#C9A25E"/><circle cx="176" cy="151" r="6.8" fill="url(#hm-ball-gold-{$uid})"/><path d="M172.5 148.5 A3 3 0 0 1 176 146.5" fill="none" stroke="#FFFFFF" stroke-width="1.2" stroke-linecap="round" opacity="0.75"/>
    <rect x="122" y="150" width="4" height="3" fill="#C9A25E"/><circle cx="124" cy="159" r="6.5" fill="url(#hm-ball-red-{$uid})"/><path d="M120.5 156.5 A3 3 0 0 1 124 154.5" fill="none" stroke="#FFFFFF" stroke-width="1.2" stroke-linecap="round" opacity="0.75"/>
    <rect x="102" y="204" width="4" height="3" fill="#C9A25E"/><circle cx="104" cy="214" r="7.5" fill="url(#hm-ball-gold-{$uid})"/><path d="M100 211 A3.5 3.5 0 0 1 104 209" fill="none" stroke="#FFFFFF" stroke-width="1.3" stroke-linecap="round" opacity="0.75"/>
    <rect x="166" y="210" width="4" height="3" fill="#C9A25E"/><circle cx="168" cy="220" r="8" fill="url(#hm-ball-red-{$uid})"/><path d="M164 217 A3.5 3.5 0 0 1 168 214.5" fill="none" stroke="#FFFFFF" stroke-width="1.3" stroke-linecap="round" opacity="0.75"/>
    <rect x="208" y="200" width="4" height="3" fill="#C9A25E"/><circle cx="210" cy="210" r="7.2" fill="url(#hm-ball-red-{$uid})"/><path d="M206.5 207.5 A3 3 0 0 1 210 205.5" fill="none" stroke="#FFFFFF" stroke-width="1.2" stroke-linecap="round" opacity="0.75"/>
    <rect x="86" y="264" width="4" height="3" fill="#C9A25E"/><circle cx="88" cy="275" r="8.2" fill="url(#hm-ball-red-{$uid})"/><path d="M83.8 272 A3.8 3.8 0 0 1 88 269.5" fill="none" stroke="#FFFFFF" stroke-width="1.4" stroke-linecap="round" opacity="0.75"/>
    <rect x="148" y="274" width="4" height="3" fill="#C9A25E"/><circle cx="150" cy="285" r="8.5" fill="url(#hm-ball-gold-{$uid})"/><path d="M145.8 282 A3.8 3.8 0 0 1 150 279.5" fill="none" stroke="#FFFFFF" stroke-width="1.4" stroke-linecap="round" opacity="0.75"/>
    <rect x="218" y="264" width="4" height="3" fill="#C9A25E"/><circle cx="220" cy="275" r="8" fill="url(#hm-ball-red-{$uid})"/><path d="M216 272 A3.6 3.6 0 0 1 220 269.8" fill="none" stroke="#FFFFFF" stroke-width="1.3" stroke-linecap="round" opacity="0.75"/>
    <rect x="64" y="324" width="4" height="3" fill="#C9A25E"/><circle cx="66" cy="335" r="8.5" fill="url(#hm-ball-gold-{$uid})"/><path d="M61.8 332 A3.8 3.8 0 0 1 66 329.5" fill="none" stroke="#FFFFFF" stroke-width="1.4" stroke-linecap="round" opacity="0.75"/>
    <rect x="128" y="332" width="4" height="3" fill="#C9A25E"/><circle cx="130" cy="343" r="8.8" fill="url(#hm-ball-red-{$uid})"/><path d="M125.6 340 A4 4 0 0 1 130 337.2" fill="none" stroke="#FFFFFF" stroke-width="1.4" stroke-linecap="round" opacity="0.75"/>
    <rect x="184" y="330" width="4" height="3" fill="#C9A25E"/><circle cx="186" cy="341" r="8.2" fill="url(#hm-ball-gold-{$uid})"/><path d="M181.8 338 A3.8 3.8 0 0 1 186 335.5" fill="none" stroke="#FFFFFF" stroke-width="1.4" stroke-linecap="round" opacity="0.75"/>
    <rect x="244" y="322" width="4" height="3" fill="#C9A25E"/><circle cx="246" cy="333" r="8.2" fill="url(#hm-ball-red-{$uid})"/><path d="M241.8 330 A3.8 3.8 0 0 1 246 327.5" fill="none" stroke="#FFFFFF" stroke-width="1.4" stroke-linecap="round" opacity="0.75"/>
  </g>

  <!-- Laços de veludo vermelho -->
  <g fill="#9E1B2B" stroke="#161316" stroke-width="0.9">
    <path d="M160 198 C151 190, 144 193, 148 200 C150 204, 156 202, 160 199 Z"/>
    <path d="M160 198 C169 190, 176 193, 172 200 C170 204, 164 202, 160 199 Z"/>
    <circle cx="160" cy="199" r="2.4" fill="#C9A25E"/>
    <path d="M122 304 C113 296, 106 299, 110 306 C112 310, 118 308, 122 305 Z"/>
    <path d="M122 304 C131 296, 138 299, 134 306 C132 310, 126 308, 122 305 Z"/>
    <circle cx="122" cy="305" r="2.4" fill="#C9A25E"/>
  </g>

  <!-- Estrela radiante no topo -->
  <g class="tree-star-topper">
    <circle cx="160" cy="28" r="24" fill="url(#hm-star-glow-{$uid})"/>
    <path d="M160 6 L165.5 21 L182 22.5 L169 32.5 L173.5 48 L160 39 L146.5 48 L151 32.5 L138 22.5 L154.5 21 Z" fill="url(#hm-ball-gold-{$uid})" stroke="#FFF8E8" stroke-width="1"/>
  </g>
</svg>
SVG,

        // NATAL: Ramo festivo horizontal para divisores de seção e rodapé
        'christmas-garland-divider' => <<<SVG
<svg class="season-svg season-svg-garland" viewBox="0 0 180 34" width="140" height="27" aria-hidden="true" focusable="false">
  <path d="M14 17 Q54 7 90 17 Q126 27 166 17" fill="none" stroke="#1B4332" stroke-width="2" stroke-linecap="round"/>
  <path d="M40 13 L34 7 M54 11 L50 5 M126 21 L130 27 M142 20 L148 25" stroke="#1B4332" stroke-width="1.5" stroke-linecap="round"/>
  <circle cx="72" cy="14" r="2.8" fill="#9E1B2B"/>
  <circle cx="108" cy="20" r="2.8" fill="#9E1B2B"/>
  <path d="M90 6 L92.4 13.5 L100 16 L92.4 18.5 L90 26 L87.6 18.5 L80 16 L87.6 13.5 Z" fill="#C9A25E"/>
</svg>
SVG,

        // PÁSCOA: Arco floral azul & laranja para ambientação
        'easter-crest' => <<<SVG
<svg class="season-svg season-svg-crest" viewBox="0 0 120 90" width="110" height="82" aria-hidden="true" focusable="false">
  <path d="M22 62 Q60 28 98 62" fill="none" stroke="#2F649C" stroke-width="1.8" stroke-linecap="round"/>
  <circle cx="42" cy="48" r="4" fill="#E07A38" opacity="0.85"/>
  <circle cx="60" cy="44" r="5" fill="#2F649C" opacity="0.85"/>
  <circle cx="78" cy="48" r="4" fill="#E07A38" opacity="0.85"/>
</svg>
SVG,

        // FESTA JUNINA / PERSONALIZADO
        'festive-sparkle' => <<<SVG
<svg class="season-svg season-svg-sparkle" viewBox="0 0 56 56" width="40" height="40" aria-hidden="true" focusable="false">
  <path d="M8 12 H48" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
  <path d="M12 12 L20 28 L28 12 Z" fill="#D49A3A" opacity="0.9"/>
  <path d="M28 12 L36 28 L44 12 Z" fill="#B44D2B" opacity="0.9"/>
  <path d="M28 32 L30 38 L36 40 L30 42 L28 48 L26 42 L20 40 L26 38 Z" fill="#D49A3A"/>
</svg>
SVG,

        default => '',
    };
}

function getPortfolioCardSeasonalOrnament(string $season, int $cardIndex, string $density): ?array
{
    if ($density === 'off' || $season === 'default') {
        return null;
    }

    $allowedIndices = $density === 'low'
        ? [0, 3, 7, 11]
        : [0, 2, 4, 6, 8, 10, 12];

    if (!in_array($cardIndex, $allowedIndices, true)) {
        return null;
    }

    $ornamentsBySeason = [
        'christmas' => ['santa-hat', 'christmas-bow', 'santa-hat', 'christmas-bow'],
        'easter' => ['easter-egg', 'easter-carrot', 'easter-egg', 'easter-carrot'],
        'halloween' => ['pumpkin', 'bat', 'pumpkin', 'bat'],
        'june' => ['festive-sparkle'],
        'custom' => ['festive-sparkle'],
    ];

    $pool = $ornamentsBySeason[$season] ?? [];
    if (count($pool) === 0) {
        return null;
    }

    $posInPool = array_search($cardIndex, $allowedIndices, true);
    $kind = $pool[$posInPool % count($pool)];
    $position = ($posInPool % 2 === 0) ? 'top-left' : 'top-right';
    $svg = getSeasonalInlineSvg($kind, 'card-' . $cardIndex);

    if ($svg === '') {
        return null;
    }

    return [
        'kind' => $kind,
        'position' => $position,
        'svg' => $svg,
    ];
}

function renderSeasonalAnimationTemplates(string $season): string
{
    return match ($season) {
        'christmas' => '<template id="tpl-seasonal-particle">' . getSeasonalInlineSvg('snowflake', 'tpl') . '</template>'
            . '<template id="tpl-seasonal-mote">' . getSeasonalInlineSvg('gold-mote', 'tplc') . '</template>',
        'easter' => '<template id="tpl-seasonal-traveler">' . getSeasonalInlineSvg('easter-bunny', 'tpl') . '</template>'
            . '<template id="tpl-seasonal-petal">' . getSeasonalInlineSvg('easter-petal', 'tplp') . '</template>',
        'halloween' => '<template id="tpl-seasonal-traveler">' . getSeasonalInlineSvg('bat', 'tpl') . '</template>'
            . '<template id="tpl-seasonal-mote">' . getSeasonalInlineSvg('gold-mote', 'tplm') . '</template>',
        default => '',
    };
}
