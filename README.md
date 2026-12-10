# NinfaVTT

Plataforma web de RPG de mesa, feita para campanhas de **Daggerheart**, em português, com prioridade para a experiência da mestra e para construir mundos antes da primeira sessão.

## Recursos da primeira versão
- Instalação guiada e autenticação com senhas armazenadas via `password_hash`.
- Painel para criar vários mundos independentes, com descrições, imagens e lore.
- Gerenciamento de localizações, NPCs, personagens, anotações, itens, histórias e cenas através de registros organizados por mundo.
- Editor de capítulos, anotações e conteúdo com visibilidade pública, privada ou para a mestra.
- Biblioteca de imagens: upload local de PNG, JPG, GIF e WebP, e associação de imagem aos registros.
- Geração de **prompts de imagem** personalizados (não gera imagens sem serviço de IA configurado).
- Campanhas, convites de participantes por código e vínculo de personagens.
- Mesa compartilhada por campanha, com posições de tokens, mapa enviado pela mestra, anotações da sessão e atualizações por polling.
- Rolagens de Duality Dice (2d12), com cálculo de resultado, esperança/medo e histórico persistente.
- Fichas editáveis com atributos de Daggerheart, HP, stress, esperança e evasão.

## Hospedagem
Projetado para PHP >= 8.1, MySQL >= 8 e hospedagem compartilhada com Apache (HostGator/cPanel). Não exige Docker nem daemon WebSocket. Sincronização inicial via polling.

### Instalação
1. Configure o DocumentRoot para `public/` ou envie **o conteúdo** de `public/` para a pasta pública. O diretório `app/` e o arquivo `config.php` precisam ficar fora da pasta pública.
2. Copie `config.example.php` para `config.php` e preencha os valores do banco, `BASE_URL` e `APP_KEY` (string aleatória longa).
3. Importe `database/schema.sql` no MySQL.
4. Abra `/install.php`, crie a primeira conta de mestra e **remova/renomeie** o instalador após concluir. O instalador só está disponível se nenhum usuário existir no banco.
5. Entre em `/index.php`. A primeira conta é a administradora e mestra.
6. A pasta `public/uploads/` precisa ter permissão de escrita pelo PHP. Nunca execute scripts enviados para ela.

Uma configuração comum na HostGator é manter `app/`, `config.php` e `database/` fora de `public_html`, copiando `public/` para o diretório publicado. Para simplificar o ambiente local, o servidor embutido pode ser iniciado em `public/` com `php -S localhost:8080`; nesse caso `index.php` precisa alcançar `../app/`.

### Segurança
- Ações de escrita usam CSRF token e checagem de login/role.
- Imagens são validadas via MIME, com limite de 8MB e nomes randômicos.
- `uploads/.htaccess` impede execução de arquivos PHP sob Apache.
- Consultas com PDO parametrizado e HTML escapado.
- Servidor autoritativo para rolagens (sem confiar nos dados rolados pelo navegador).
- Dados privados de mundo não são incluídos nas respostas para jogadores.

## Atenção à estrutura de hospedagem
O projeto usa caminhos relativos baseados em `dirname(__DIR__)`. Se copiar **somente** os arquivos de `public/` para `public_html/`, será necessário ajustar os imports em `index.php`, `api.php` e `install.php` para apontar a `app/` fora da pasta pública. Como alternativa, configure o DocumentRoot da aplicação diretamente para `public/`, mantendo todo o repositório acima do diretório público. Não exponha `app/`, `config.php` ou `database/` pela web.

## Status e próximos passos
Esta é uma **primeira implementação de base**, não um VTT final com todas as regras do Daggerheart. Combate completo, cartas de domínio, visão/fog-of-war, controle de permissões por token e geração efetiva de ilustrações com IA serão evoluídos depois. Ainda não existe infraestrutura para hospedagem, usuários reais nem API de imagens configurada.

O Daggerheart é propriedade de seus respectivos titulares. NinfaVTT não inclui artes, textos de cartas ou livros oficiais; os usuários podem criar conteúdo próprio e observar as licenças aplicáveis.

### Organização
- `app/bootstrap.php`: autenticação, sessão, PDO e helpers
- `app/actions.php`: regras de escrita e validação
- `public/index.php`: interface e rotas
- `public/api.php`: sincronização da mesa
- `public/install.php`: criação do primeiro usuário
- `public/assets/`: CSS e JavaScript
- `database/schema.sql`: estrutura de dados
