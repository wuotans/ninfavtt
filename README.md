# NinfaVTT

Mesa virtual de RPG em português para campanhas de **Daggerheart**, com editor de mundos, mapas multiplayer e IA Gemini. Desenvolvido com **PHP 8.1+, MySQL e JavaScript**, sem Docker, para hospedagem compartilhada HostGator.

## Links
- Repositório: https://github.com/wuotans/ninfavtt
- Produção planejada: https://pantanalweb.com.br/ninfavtt/
- Criar primeira conta após deploy: https://pantanalweb.com.br/ninfavtt/install.php
- Aplicar migrações, logado como admin: https://pantanalweb.com.br/ninfavtt/migrate.php
- Regras SRD: https://www.daggerheart.com/

## Configurar GitHub Secrets

Settings → Secrets and variables → Actions → Repository secrets:

| Nome | Descrição |
|---|---|
| `FTP_SERVER` | Domínio FTP correspondente ao certificado TLS da HostGator |
| `FTP_USERNAME` | Usuário FTP |
| `FTP_PASSWORD` | Senha FTP |
| `DB_HOST` | Servidor MySQL (geralmente `localhost`) |
| `DB_NAME` | Banco de dados criado no cPanel |
| `DB_USER` | Usuário MySQL com acesso ao banco |
| `DB_PASS` | **Senha MySQL obrigatória** |
| `APP_KEY` | Chave aleatória de 32 bytes em hexadecimal (`openssl rand -hex 32`) |
| `GEMINI_API_KEY` | Chave do Gemini API (restrita e rotacionada) |
| `FTP_SERVER_DIR` | Opcional, destino FTP; padrão `/public_html/ninfavtt/` |
| `INSTALL_TOKEN` | Opcional, token de instalação com ao menos 16 caracteres |

O workflow **não usa CPANEL_USER**. O FTP deve ter permissão de gravação em `public_html/ninfavtt`.

**Atenção**: se seu usuário FTP tem como raiz `public_html/`, cadastre `FTP_SERVER_DIR` com `/ninfavtt/` em vez de `/public_html/ninfavtt/`. Confira onde o FTP deposita arquivos antes de abrir o instalador. Evite usar um endereço IP no FTP_SERVER se o certificado FTPS está emitido para um nome DNS.

## Instalação inicial

1. No cPanel, crie o banco MySQL e um usuário com permissões para esse banco.
2. Preencha os Secrets, principalmente `DB_PASS`.
3. Em Actions → **Deploy NinfaVTT (HostGator)**, execute `workflow_dispatch`, ou faça push na branch `main`.
4. Confira se a etapa **Publish over FTPS** terminou com sucesso. O deploy não cria banco pelo FTP: apenas instala as tabelas no primeiro acesso autenticado ao instalador.
5. Entre em `https://pantanalweb.com.br/ninfavtt/install.php`.
6. Informe o `INSTALL_TOKEN`, se configurado. Caso contrário, utilize a **senha do MySQL** cadastrada em `DB_PASS` como código de instalação (mínimo 12 caracteres).
7. Crie o usuário administrador e faça login.
8. Acesse `https://pantanalweb.com.br/ninfavtt/` e crie um mundo, uma campanha e um mapa.

Se o site já tiver usuários anteriores, acesse `migrate.php` logado como administrador para aplicar a migração v2 sem apagar os dados existentes.

**Importante:** a versão de produção ainda precisa ser testada em uma conta HostGator real. Se as extensões PHP `pdo_mysql`, `curl`, `mbstring` ou `fileinfo` não estiverem habilitadas, configure-as no cPanel.

## Organização do deploy

A Action monta uma pasta temporária `release/` e envia para `public_html/ninfavtt/`:

```text
public_html/ninfavtt/
├── .htaccess
├── app/                   # acesso HTTP negado
├── database/              # acesso HTTP negado
├── config.php             # gerado a partir de Secrets; HTTP negado
├── assets/
├── uploads/               # imagens persistentes
├── index.php
├── studio.php             # nova mesa
├── studio-api.php
├── ai.php
├── api.php
├── install.php
└── migrate.php
```

O `.htaccess` bloqueia acesso ao PHP privado, SQL e configuração. O deploy não usa limpeza total e exclui imagens do sincronizador FTP, mas **é recomendável fazer backup do banco e dos arquivos `uploads/`** antes de atualizações. Não utilize o FTP-Deploy-Action com `dangerous-clean-slate: true`.

## Funcionalidades implementadas em código

### Criação de mundos
- Mundo com capa e introdução editáveis.
- Enciclopédia de regiões, facções, NPCs, criaturas, itens, capítulos, missões, locais, cenas e anotações.
- Relações pai/filho, edição, exclusão, visibilidade privada/pública e imagens.
- Geração de arte original com Gemini, categorizada e salva como registro do mundo.
- Assistente narrativo do Gemini com contexto dos registros já cadastrados (o texto retornado deve ser revisado pela mestra).

### Campanhas e VTT
- Contas, convite de campanha, ficha de personagem e dados compartilhados.
- Mesa clássica e **Estúdio avançado** (`studio.php?id=ID`), ambos associados à mesma campanha.
- Upload de mapas e biblioteca de cenas; publicar cena a partir de imagens geradas pela IA.
- Zoom, pan, grid, medição aproximada, marcadores, desenho livre, paredes visuais, luzes, ambiente escuro e neblina de guerra por células.
- Tokens de jogadores e adversários, movimentação via controles autorizados, chat e eventos.
- **Limitações atuais:** não há linha de visão segura por personagem, bloqueio físico de movimento por paredes, renderização 3D ou WebSocket. Mapas e máscaras são sincronizados por polling a cada alguns segundos; arquivos de imagens são públicos mediante URL não indexada e não devem conter segredos reais. Fog of War é uma ferramenta narrativa visual, não um mecanismo de proteção criptográfica.

### Mecânicas Daggerheart
- Duality Dice, sucesso/falha com Hope ou Fear, crítico, rolagens de reação, vantagem/desvantagem.
- Fear do GM, Spotlight, HP/Stress/Hope, dano por Major/Severe, Armor Slots, dano massivo opcional.
- Contadores, adversários, dados de dano, dano crítico, experiências e condições customizadas.
- Cartas de domínio originais criadas pela mestra; Loadout (até cinco cartas) e Vault; consumo de Hope/Stress ao utilizar cartas.
- Inventário, descansos curtos/longos com ações e limites, Fear de descansos.
- Tag Team em duas etapas, Death Moves e cicatrizes de Hope.

**Limitações de regras:** não inclui um catálogo licenciado completo de cartas/classes/adversários oficiais, nem automatiza todos os talentos de classe, efeitos de itens, alcance/posicionamento narrativo, consentimento do parceiro no Tag Team, cura de outros personagens, campanhas com versões distintas do sistema ou todas as exceções da SRD. O resultado narrativo continua sob controle da mestra.

## Custos e segurança de IA

A assinatura Gemini (consumidor) não é equivalente à cobrança da API. Modelos padrão configurados:
- Narrativa: `gemini-flash-latest`.
- Imagens: `gemini-2.5-flash-image`.

Disponibilidade, tarifas e quotas variam conforme o projeto Google. As chaves nunca são expostas ao navegador; chamadas ao Gemini ocorrem no backend. **Revogue quaisquer chaves compartilhadas em conversas ou repositórios públicos**.

## Referência e licença

Esta plataforma é independente de Darrington Press e Critical Role. Daggerheart e suas marcas pertencem aos respectivos titulares. Não há distribuição de livro, ilustrações ou conteúdo textual protegido do jogo junto com este repositório. Consulte a licença da Darrington Press caso pretenda publicar conteúdo derivado do SRD.

## Status de testes

O workflow executa `php -l` nos PHP e `node --check` nos scripts JavaScript antes de publicar. Isso detecta **erros sintáticos**, mas não substitui testes com MySQL, Gemini e usuários conectados. Também é necessário validar permissões FTP, criação de tabelas, rolagens, imagens e compatibilidade do navegador na HostGator.
