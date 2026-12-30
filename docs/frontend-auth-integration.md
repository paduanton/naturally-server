# Integração do frontend com as jornadas de autenticação

O contrato das jornadas está na revisão `1.1.0` do
[OpenAPI de Identity](../runtime/resources/contracts/identity.openapi.json).
As rotas da interface abaixo são consumidas pelo Angular. Os exemplos usam a
origem reservada `https://naturally.test`.

## Sessão e transporte

- Angular e BFF compartilham esquema, host e porta públicos. Use caminhos
  relativos sob `/api/v1` e permita o envio do cookie de sessão pelo navegador.
- Antes de escrever, use `GET /api/v1/auth/csrf-cookie` e envie o valor
  decodificado de `XSRF-TOKEN` em `X-XSRF-TOKEN`. Envie
  `Content-Type: application/json` e `Accept: application/json` nas chamadas
  programáticas aplicáveis. O login regenera a sessão e o CSRF. Leia o cookie
  novamente antes de cada escrita posterior.
- A fonte de verdade é `GET /api/v1/auth/me`. O `200` retorna a conta e
  `data.email_verified`. O `401` informa sessão ausente ou inválida.
- O BFF valida a origem e o host antes de escolher a resposta de apresentação.
  Os retornos por navegação trazem `Cache-Control: no-store, private` e
  `Referrer-Policy: no-referrer`. Respostas JSON sensíveis também usam `no-store`.
  Use `X-Request-ID` e `correlation_id` para suporte.
- Escreva sob demanda do usuário. Um `419` exige atualizar a preparação CSRF
  e pedir uma nova tentativa. Respeite `Retry-After` em `429`. Trate `503`
  e timeout como indisponibilidade e consulte a sessão ou o estado antes de
  oferecer outra tentativa.

## Confirmação de e-mail

1. O link enviado por e-mail é um `GET /api/v1/auth/email/verify/{id}/{hash}`
   assinado pelo BFF. Links novos carregam a sinalização assinada da jornada,
   a revisão do endereço, assinatura e validade de até 60 minutos.
2. Abra o link por navegação. O BFF guarda a intenção na sessão criptografada
   e retorna `303`. Sessões anônimas seguem para
   `/auth/login?intent=email-verification`. O titular autenticado segue para
   `/auth/email-verification?result=ready`.
3. Após login disparado pela intenção fixa `email-verification`, o Angular
   volta para `/auth/email-verification` e apresenta **Confirmar e-mail**.
   Um clique envia `POST /api/v1/auth/email/verify` com corpo `{}`, sessão
   do titular e CSRF. A intenção permanece associada à sessão regenerada.
4. O `204` indica que o endereço atual está verificado. Consulte `/auth/me`
   antes de apresentar a conclusão. Repetir um POST com a mesma intenção atual
   e válida retorna `204` sem emitir outro evento de verificação.
5. Uma intenção ausente, expirada, substituída ou pertencente a outra conta
   retorna `403` em JSON na confirmação. Oriente a abrir o link mais recente
   ou solicitar outro. Em `account-mismatch`, ofereça troca de conta com
   consentimento e peça para reabrir o link depois do logout e do novo login.

```mermaid
sequenceDiagram
    actor Pessoa
    participant SPA as Angular
    participant BFF as BFF
    Pessoa->>BFF: Abre link assinado do e-mail
    BFF-->>SPA: 303 para login ou página de confirmação
    opt Sessão anônima
        Pessoa->>SPA: Entra na conta
        SPA->>BFF: POST login com CSRF
        BFF-->>SPA: 204 e sessão regenerada
    end
    Pessoa->>SPA: Confirma o e-mail
    SPA->>BFF: POST email/verify com CSRF
    BFF-->>SPA: 204
    SPA->>BFF: GET auth/me
    BFF-->>SPA: Estado atual do e-mail
```

| Entrada | Resposta | Interpretação no cliente |
| --- | --- | --- |
| Link novo aberto como documento | 303 com `Location` fixo | Apresentar o próximo passo da jornada |
| `HEAD` sobre link válido na mesma origem | 405 com `Allow: GET` | A consulta não confirma o endereço |
| Pré-carregamento reconhecido do link | 204 vazio | A consulta não confirma nem grava a intenção |
| `GET` programático com link assinado anterior e sessão do titular | 204 ou Problem Details | Compatibilidade de URLs legadas durante a validade original |
| Origem ou host incompatíveis | 403 | Rejeição no BFF antes da negociação |
| `POST email/verify` | 204, 400, 401, 403, 415, 419, 422, 429, 500 ou 503 | Enviar exatamente um objeto JSON vazio. JSON malformado retorna 400 e outros valores JSON retornam 422 |
| `POST email/verification-notification` | 202 vazio em caso de aceite | O envio de um novo link invalida a emissão anterior do fluxo do navegador |

Os únicos parâmetros públicos do handoff de e-mail são `intent=email-verification`
e `result` com `ready`, `invalid`, `account-mismatch`, `rate-limited` ou
`unavailable`. Esses valores orientam a interface. O backend mantém a assinatura
e os dados da prova no fluxo original ou na sessão. Destinos são fixos e os
redirecionamentos não carregam a URL assinada.

Exemplo da escrita que encerra a jornada, após preparar sessão e CSRF.

```http
POST /api/v1/auth/email/verify HTTP/1.1
Host: naturally.test
Origin: https://naturally.test
Accept: application/json
Content-Type: application/json
X-XSRF-TOKEN: <valor lido do cookie>

{}
```

## Retorno do OAuth

Inicie a autorização com um POST autenticado ou anônimo conforme o propósito
da tabela, sempre com CSRF. Abra somente o destino `data.authorization_url`
validado para o provedor selecionado. O callback permanece no BFF, consome
estado de uso único, valida o vínculo com a sessão e usa PKCE nos fluxos que
já o exigem. O estado do OAuth expira em 10 minutos. O Angular recebe
uma navegação para a mesma origem.

| Resultado | Caminho ou parâmetro |
| --- | --- |
| Login ou restauração social concluídos | `/auth/complete` |
| Cadastro social pendente | `/auth/social/complete` |
| Vínculo ou reautenticação concluídos | `/settings/security` |
| Provedor negou um estado válido | `result=cancelled` em `/auth/complete` ou `/settings/security` conforme o propósito |
| Callback inválido, expirado ou repetido | `/auth/complete?result=invalid` |
| Conflito no vínculo ou no estado da conta | `/auth/complete?result=conflict` |
| Confirmação recente exigida novamente | `/auth/complete?result=reauthentication-required` |
| Limite excedido | `/auth/complete?result=rate-limited` com `Retry-After` quando presente |
| Indisponibilidade ou falha interna | `/auth/complete?result=unavailable` |

No popup, verifique `event.origin` e `event.source`. Limite a mensagem entre
janelas ao sinal de conclusão e aos códigos públicos da tabela. O BFF trata o
código de autorização, o estado e os tokens do provedor antes de redirecionar
para a SPA. Em uma aba comum, trate o mesmo resultado na página de destino.
Consulte `/auth/me` e, se houver cadastro pendente, consulte
`GET /api/v1/auth/social/registration`. Para um vínculo, leia a lista de
provedores da conta. Para reautenticação, retome a operação que aplica a
verificação de autenticação recente no servidor. Uma sessão que já existia
antes da tentativa não prova que o vínculo ou a reautenticação funcionaram.

Em chamadas programáticas com JSON, os erros continuam em Problem Details.
Callbacks bem-sucedidos retornam 303, inclusive ao consumidor programático.

## Matriz das jornadas

Os caminhos HTTP nesta tabela partem de `/api/v1`. Os caminhos de tela
são absolutos na origem da SPA.

| Jornada | Início e responsabilidade do BFF | Tela, retorno e expiração |
| --- | --- | --- |
| Cadastro local | `POST /auth/register` com CSRF, cria sessão e envia a verificação após persistência | Orientar a abrir o e-mail. O estado vem de `/auth/me` |
| Confirmação inicial | `GET /auth/email/verify/{id}/{hash}` e `POST /auth/email/verify` | `/auth/email-verification` ou login com intenção fixa. Prova de até 60 min |
| Reenvio | `POST /auth/email/verification-notification` com sessão e CSRF, sujeito a limite por conta e IP | Exibir aceite após `202`. Orientar uso do link mais recente |
| Troca e reconfirmação | `PUT /users/me/email` com sessão, CSRF e autenticação recente. Uma troca efetiva revoga as sessões e a verificação anterior | Após a troca, permitir novo login e seguir a confirmação de e-mail |
| Solicitação de recuperação | `POST /auth/password/recovery` anônimo com CSRF. Resposta `202` uniforme | Mostrar instruções genéricas, independentemente da existência da conta |
| Redefinição de senha | `POST /auth/password/reset` anônimo com CSRF, consome prova de 30 min e revoga sessões | `/auth/reset-password` lê e limpa o fragmento, envia a prova no JSON e encaminha ao login após `204` |
| Solicitação de restauração local | `POST /auth/account/restoration` anônimo com CSRF. Resposta `202` uniforme | Orientar a conferir a caixa de entrada |
| Restauração local | `POST /auth/account/restore` anônimo com CSRF, consome prova de 30 min e revoga sessões | `/auth/restore-account` lê e limpa o fragmento, envia a prova no JSON e encaminha ao login após `204` |
| Restauração social | `POST /auth/social/{provider}/restoration` com sessão de visitante e CSRF. O callback verifica a conta elegível | `/auth/complete` e nova leitura de `/auth/me` |
| Cadastro social pendente | `GET /auth/social/registration` consulta. `POST` conclui e `DELETE` cancela com CSRF | `/auth/social/complete` apresenta o formulário no navegador original. Reinicie a autorização OAuth ao expirar a janela de 10 min |
| Comprovação no cadastro social | `POST /auth/social/registration/email` solicita e `POST /auth/social/registration/email/verify` comprova a caixa postal com CSRF | O e-mail abre `/auth/social/verify-email#token=…` no navegador original. Após `204`, volte a `/auth/social/complete`. A prova vence junto ao cadastro pendente |
| Login com Google, Facebook e X | `POST /auth/social/{provider}/authorization` com sessão de visitante e CSRF | Usar popup ou aba. `/auth/complete` consulta a conta e `/auth/social/complete` consulta o cadastro pendente |
| Vínculo de provedor | `POST /users/me/social-accounts/{provider}/authorization` com sessão, CSRF e autenticação recente | `/settings/security` consulta os vínculos após o callback |
| Reautenticação social | `POST /auth/social/{provider}/confirmation` com sessão e CSRF | `/settings/security` retoma o comando protegido após confirmação |
| Cancelamento ou erro do provedor | `GET /auth/social/{provider}/callback`. Valida estado antes de reconhecer o cancelamento | Usar os códigos públicos da tabela de retorno. Nova tentativa começa pela autorização |

Os links de recuperação e restauração transportam a prova temporária e o
endereço no fragmento. Extraia em memória, limpe o fragmento com
`history.replaceState` e envie a prova no JSON da operação. Use a sessão
de visitante. Procure o tratamento de expiração e retomada de cada operação
no [OpenAPI](../runtime/resources/contracts/identity.openapi.json). Exclua
assinaturas, tokens, fragmentos e dados pessoais de telemetria e logs.

A página `/auth/social/verify-email` também limpa o fragmento e envia
somente `{ "token": "…" }` no JSON. Preserve o cookie de visitante que
iniciou o cadastro. A verificação registra a prova da caixa postal na
sessão e retorna `204`. A conclusão do cadastro continua pelo formulário
em `/auth/social/complete`. Um reenvio invalida a prova anterior. Depois
da expiração do cadastro pendente, reinicie o OAuth.

## Desenvolvimento e verificações E2E

- A configuração `app.url` deve corresponder à origem pública do Angular,
  incluindo a porta no desenvolvimento. Encaminhe `/api` pelo proxy do
  Angular e mantenha a origem e o host que o BFF espera. A URL assinada usa
  a mesma configuração.
- Execute a migration de `email_verification_revision` antes de iniciar o
  runtime que gera as novas mensagens. Use os volumes locais e o Mailpit
  descritos no [runtime](runtime.md).
- Exercite cadastro, envio real via Mailpit, link aberto sem sessão em outro
  navegador, login, botão de confirmação e leitura de `email_verified`.
  Teste também HEAD, prefetch, conta incorreta, expiração, reenvio, repetição
  e política de logs da origem.
- Para OAuth, cubra aba e popup, login ou cadastro pendente, cancelamento,
  conflito e indisponibilidade com provedores simulados. A homologação dos
  provedores reais, ingress HTTPS e proxy pertence ao ambiente autorizado.
- Clientes que automatizavam o clique no e-mail devem migrar para o botão
  explícito de confirmação. URLs antigas sem marcação ainda preservam o
  contrato programático documentado durante sua validade. A interface pode
  verificar seu contrato comparando esta revisão com o OpenAPI do BFF.
