<?php
// Configuração do painel /stats deste site. É o único arquivo que muda de um site para outro.
return [
    'nome'        => 'Orquestra Continental de Jaú',      // aparece no topo do painel; também é tirado do começo/fim dos títulos das páginas
    'dominio'     => 'orquestracontinentaldejau.com.br',  // sem www; visitas vindas do próprio site não contam como origem
    'pasta_dados' => 'ocj-stats',                         // pasta criada ao lado do public_html para o banco e a base de localização
    'chave_local' => 'stats_nostats',                     // localStorage que marca "não contar este navegador" (igual ao de beacon.js)
    'cor'         => '#d4a94e',                           // cor de destaque (dourado --ouro do style.css)
    'cor_borda'   => '#b8913a',                           // tom mais escuro da cor de destaque
    'cor_link'    => '#7a5a1a',                           // cor dos links (contraste 6,3:1 sobre branco)
    'icone'       => '/favicon.svg',                   // ícone da aba do painel (caminho no site; '' = nenhum)
];
