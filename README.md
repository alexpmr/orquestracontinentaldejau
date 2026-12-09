# Orquestra Continental de Jaú

Site sobre a Orquestra Continental de Jaú (1942), a mais famosa orquestra de bailes do interior paulista.

Publicado em **https://www.orquestracontinentaldejau.com.br**

## Estrutura

- `index.html` — página única: história, números, linha do tempo, álbum de fotos, músicos, discografia e tocador de músicas
- `en/`, `es/`, `fr/`, `it/` — a mesma página em inglês, espanhol, francês e italiano
- `style.css` — visual inspirado nos bailes de gala dos anos dourados
- `img/` — fotos do acervo do site antigo e capas dos discos
- `audio/` — faixas do CD *Baile de Gala* e dos volumes 3 e 4
- `.htaccess` — configuração do servidor: HTTPS com `www`, página 404, cache e bloqueio da pasta `.git`
- `404.html` — página de erro
- `favicon.svg`, `favicon.ico`, `apple-touch-icon.png` — ícone da aba (clave de sol)

Site estático, sem build: basta abrir `index.html` no navegador.

## Publicação (Hostinger)

O Git da Hostinger acompanha o branch `main` e publica no `public_html` automaticamente. Tudo que entra no `main` (por exemplo, um pull request aprovado) vai ao ar em seguida.

Configuração no hPanel (**Sites → Gerenciar → Avançado → Git**, uma vez só, com `public_html` vazio):

| Campo | Valor |
| --- | --- |
| Repositório | `https://github.com/alexpmr/orquestracontinentaldejau` |
| Branch | `main` |
| Diretório | `public_html` (em branco, se o campo for relativo a ele) |
| Auto-deployment | ligado |

O domínio `orquestracontinentaldejau.com.br` precisa apontar para a Hostinger, e o SSL deve estar ativo no hPanel para o redirecionamento HTTPS funcionar.

Os arquivos do site antigo (FrontPage: `_vti_*`, `.htaccess` antigo, livro de visitas) devem ser guardados fora do `public_html` antes de ligar o Git; o novo `.htaccess` substitui o antigo.

## Fontes

Encarte do CD *Baile de Gala* (1996), IMMuB e Jornal da Unicamp. Links no rodapé do site.
