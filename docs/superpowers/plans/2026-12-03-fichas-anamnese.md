# Fichas de anamnese (v0.11.0) — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fichas de anamnese por procedimento (toxina, ácido hialurônico, bioestimulador) com termo de consentimento assinado na tela, plano de tratamento e PDF.

**Architecture:** Domínio novo `app/Domain/Fichas`: `FichaModelo` (blocos editáveis) e `Ficha` (cópia congelada do modelo + respostas + assinaturas), com as transições em `FichaFluxo`. A aplicação reaproveita `MapaAplicacao`, ligado à ficha. Telas da equipe em Filament; telas que o paciente segura (termo, revogação) em Blade sem menu.

**Tech Stack:** Laravel 12, Filament 4, PostgreSQL 17 (RLS), Pest 3, Gotenberg. Nenhuma dependência nova.

**Spec:** [../specs/2026-12-03-fichas-anamnese-design.md](../specs/2026-12-03-fichas-anamnese-design.md) · textos em `docs/modelos/textos/` · telas em `docs/mockups/mockups-v0.11-fichas.html`

## Global Constraints
- Modelos de clínica usam `PertenceAConta`; nunca contornar o `ContaScope`. Tabela nova com `conta_id` chama `App\Support\Rls::proteger('tabela')` na migration.
- Migrar: `docker compose exec app php artisan migrate --database=pgsql_admin`, depois `docker compose exec app php artisan es:banco:preparar`.
- Testes: `docker compose exec app php -d memory_limit=512M vendor/bin/pest` (usar `--filter=NomeDoArquivo` por tarefa). Testes em `tests/Feature`, com `require_once __DIR__.'/../Support.php'` (`criarConta`, `criarUsuario`, `comoConta`).
- Resources Filament definem `$slug` e rotas relativas; closures de Tab/consulta usam `$query`.
- Textos em português do Brasil, linguagem simples; alvos de toque ≥ 44px; cores de `docs/DESIGN-SYSTEM.md`.
- Dados de exemplo fictícios. Respostas de saúde nunca vão para log.
- Nenhuma marca, fabricante ou produto comercial em código, seeds, telas, PDF ou ajuda; a origem só em `docs/modelos/ORIGEM-DOS-TEXTOS.md`.
- Alerta nunca bloqueia.
- Nada em `D:\PS_RICARDO\Pessoal\RAContabilidade\Claude\Sistemas\analisa-facil` é alterado.
- Branch `feature/fichas-anamnese` a partir de `develop`; um commit por tarefa, com `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`. Não fazer push nem incluir o PDF original sem pedido.

## Review Focus
1. Respostas ou produto mudam em outra aba enquanto o paciente lê o termo → a assinatura é recusada e a tela pede para reler (Tarefa 4).
2. Toque duplo em "Assinar" ou "Finalizar" → uma só assinatura; a segunda não sobrescreve data nem imagem (Tarefas 4 e 8).
3. Paciente sem data de nascimento → alerta "confira a idade", sem erro (Tarefa 2).
4. "Repetir último" mapa depois de uma ficha de ácido hialurônico → não copia mL para um mapa de toxina (Tarefa 6).
5. Quadro de assinatura vazio, arquivo que não é PNG ou grande demais → mensagem clara, nada gravado (Tarefa 4).

## Estrutura de arquivos
| Caminho | Responsabilidade |
|---|---|
| `database/migrations/2026_12_08_100000_create_fichas.php` | tabelas e colunas novas, RLS, modelos para clínicas existentes |
| `app/Domain/Fichas/{TipoPlano,StatusFicha}.php` | enums |
| `app/Domain/Fichas/Models/{FichaModelo,Ficha}.php` | dados e travamento |
| `app/Domain/Fichas/ModelosPadrao.php` | os três modelos (perguntas e textos) |
| `app/Domain/Fichas/{Alertas,PermissoesFicha,FichaFluxo,TermoRenderizado,AssinaturaImagem}.php` | regras |
| `app/Domain/Fichas/Exceptions/{FichaTravada,FichaInvalida}.php` | erros com mensagem para o usuário |
| `resources/fichas/termos/*.md` | textos (copiados de `docs/modelos/textos/`) |
| `app/Filament/Clinica/Resources/Fichas/**` | lista, nova, anamnese, ver, aplicação |
| `app/Filament/Clinica/Resources/FichaModelos/**` | edição de modelos |
| `app/Filament/Clinica/Pages/ConfiguracaoFichas.php` | opção da recepção |
| `app/Http/Controllers/FichasController.php` | termo, revogação, PDF, etiquetas |
| `resources/views/fichas/{layout,termo,revogar,devolver}.blade.php`, `resources/views/pdf/ficha.blade.php` | telas do paciente e PDF |

---

# Etapa 1 — Modelos e anamnese

### Task 1: Dados e os três modelos padrão

**Files:** Create: migration, enums, models, `ModelosPadrao.php`, `resources/fichas/termos/{toxina,acido-hialuronico,bioestimulador}-paciente.md` e `{imagem,produto,profissional,revogacao}.md` · Modify: `app/Domain/Contas/Models/Conta.php`, `Procedimento.php` · Test: `tests/Feature/FichaModelosTest.php`

**Interfaces — Produces:**
- `enum TipoPlano: string` Unidades=`unidades`, Volume=`volume`, Sessoes=`sessoes`, Nenhum=`nenhum`; `unidade(): string` → `U`, `mL`, `frasco`, `U`.
- `enum StatusFicha: string` Rascunho=`rascunho`, Assinada=`assinada`, Finalizada=`finalizada`, Revogada=`revogada`, Substituida=`substituida` (HasLabel "Rascunho", "Assinada pelo paciente", "Finalizada", "Revogada", "Substituída"; HasColor gray, warning, success, danger, gray).
- `ficha_modelos`: conta_id, chave(40, null), nome(120), tipo_plano, conjunto_regioes(20, `padrao`), sessoes_padrao(tinyint, 3), perguntas, opcoes, produtos (json), termo_paciente, termo_produto(null), termo_imagem(null), termo_profissional, termo_revogacao (text), versao(int 1), ativo(bool true). Unique (conta_id, chave).
- `fichas`: conta_id, paciente_id, atendimento_id, ficha_modelo_id, profissional_id, criada_por, versao_anterior_id (FKs, nulos exceto conta e paciente), status, copia_modelo, respostas, alertas (json), opcao(120, null), produto_informado (json, null), aceites (json, null), assinatura_paciente_path, assinada_em, assinada_conduzida_por, hash(64), ip(45), aparelho(255), assinatura_profissional_path, finalizada_em, finalizada_por, conselho(40), conselho_numero(40), revogada_em, revogacao_motivo(500), revogacao_assinatura_path.
- `mapas_aplicacao`: + ficha_id (FK null), unidade(10, `U`), sessao(tinyint null), conjunto_regioes(20, `padrao`), fotos_etiquetas(json null). `procedimentos.ficha_modelo_id`; `users.conselho`, `users.conselho_numero`; `contas.fichas_recepcao_preenche` bool false.
- `ModelosPadrao::criarPara(Conta $conta): void` — idempotente por `chave` (`toxina`, `acido_hialuronico`, `bioestimulador`); liga procedimentos sem modelo cujo nome contenha "toxina", "hialur" ou "bioestim" (sem diferenciar maiúsculas). Chamado em `Conta::created` e, na migration, para cada conta existente.
- `FichaModelo::copia(): array` com as chaves `nome, tipo_plano, conjunto_regioes, sessoes_padrao, perguntas, opcoes, produtos, termo_paciente, termo_produto, termo_imagem, termo_profissional, termo_revogacao, versao`.
- Pergunta: `{id, texto, tipo: 'sim_nao'|'texto', alerta: bool, aviso: ?string, origem: ?'alergias'|'medicamentos'}`. Opção: `{nome, descricao}`.
- Relações: `Ficha::paciente()` (withTrashed), `atendimento()`, `modelo()`, `profissional()`, `mapas()`; `Paciente::fichas()`.

**Conteúdo dos modelos** (`id` — texto — A = gera alerta):

Comuns, nesta ordem: `gestante` Está grávida ou amamentando? A · `autoimune` Tem doença autoimune ou reumática? A · `hemorragia` Usa anticoagulante, AAS/aspirina, vitamina E acima de 400 mg/dia ou Ginkgo biloba? A · `infeccao` Tem infecção ou lesão na área a tratar? A · `reacao` Já teve reação em um procedimento estético? A · `fez_antes` Já fez este procedimento? Quando e com qual produto? · `doencas` Tem alguma doença em tratamento? · `cirurgias` Já fez cirurgias? · `fuma` Você fuma? · `sol` Toma sol com frequência? · texto: `alergias` Alergias (origem alergias) · `medicamentos` Medicamentos em uso (origem medicamentos) · `queixa` Queixa principal e o que espera do resultado.

Extras (depois de `infeccao`): toxina `neuromuscular` Tem doença neuromuscular? A, `aminoglicosideo` Está usando antibiótico aminoglicosídeo? A. Ácido: `alergia_ah` Tem alergia a ácido hialurônico? A, `alergia_anestesico` Tem alergia a anestésico local? A. Bioestimulador: `alergia_bio` Tem alergia a ácido poli-L-láctico ou hidroxiapatita de cálcio? A, `queloide` Tem tendência a queloide ou cicatriz grossa? A, `autoinflamatoria` Tem doença autoinflamatória? A.

Plano: toxina `unidades`/`toxina`; ácido `volume`/`padrao`; bioestimulador `sessoes`/`padrao`, 3 sessões, opções PLLA e CaHA (nomes e descrições de `comuns.md`). `produtos` vazio nos três. `termo_produto` só em toxina e ácido.

- [ ] **Step 1: Testes que falham**
```php
it('cria os três modelos para uma clínica nova, sem repetir', function () {
    $c = criarConta();
    ModelosPadrao::criarPara($c);
    comoConta($c, fn () => expect(FichaModelo::pluck('chave')->sort()->values()->all())->toBe(['acido_hialuronico', 'bioestimulador', 'toxina']));
});
it('não cita marca nem fabricante em nenhum texto', function () {
    $c = criarConta();
    $tudo = comoConta($c, fn () => FichaModelo::all()->toJson(JSON_UNESCAPED_UNICODE));
    expect(mb_strtolower($tudo))->not->toContain('rennova')->not->toContain('elleva')->not->toContain('diamond');
});
it('uma clínica não vê modelos nem fichas de outra', ...); // cria ficha em A; em B, FichaModelo::find e Ficha::find do id de A são null
```
Acrescentar ao mesmo arquivo: bioestimulador tem `opcoes` com 2 itens e `sessoes_padrao` 3; toxina contém a pergunta `neuromuscular` com `alerta` true.
- [ ] **Step 2:** `... pest --filter=FichaModelos` → FAIL (classe inexistente)
- [ ] **Step 3:** Implementar migration (com `Rls::proteger('ficha_modelos')` e `Rls::proteger('fichas')`, só em pgsql), enums, models (`$guarded = ['id','conta_id']`, casts) e `ModelosPadrao`; copiar os textos para `resources/fichas/termos/` separando as seções de `comuns.md`.
- [ ] **Step 4:** `--filter=FichaModelos` e `--filter=Rls` → PASS
- [ ] **Step 5:** Migrar o banco local e rodar `es:banco:preparar`; commit `feat: modelos de ficha de anamnese`

### Task 2: Alertas, permissões, criação e travamento

**Files:** Create: `Alertas.php`, `PermissoesFicha.php`, `FichaFluxo.php`, exceções · Modify: `Ficha.php` · Test: `tests/Feature/FichaRegrasTest.php`

**Interfaces — Produces:**
- `Alertas::calcular(array $perguntas, array $respostas, Paciente $p): list<string>`; resposta por id: `['v' => 'sim'|'nao'|'nao_sei'|string, 'detalhe' => ?string]`. Pergunta com alerta: `sim` → "{texto} Sim" + " — {detalhe}"; `nao_sei` → "Confirmar: {texto}". Idade < 18 → "Menor de 18 anos."; sem data → "Data de nascimento não informada: confira a idade."
- `PermissoesFicha::atende(User $u): bool` (admin, profissional, ou recepção com `conta.fichas_recepcao_preenche`); `aplica(User $u): bool` (admin, profissional).
- `FichaFluxo::criar(Paciente $p, FichaModelo $m, ?Atendimento $a, User $por): Ficha` — grava `copia_modelo`, pré-preenche `alergias`/`medicamentos` do cadastro, calcula alertas.
- `FichaFluxo::salvarRespostas(Ficha $f, array $respostas, ?string $opcao, ?array $produto): Ficha` — descarta ids fora da cópia, limita texto a 1000, recalcula alertas; `produto` = `{nome, lote, validade}`.
- `Ficha::rascunho(): bool`. Fora de rascunho, alterar `paciente_id, copia_modelo, respostas, alertas, opcao, produto_informado, aceites, assinatura_paciente_path, assinada_em, hash, ip, aparelho` lança `FichaTravada`; excluir ficha fora de rascunho também.

- [ ] **Step 1: Testes** — `gera alerta para sim e para não sei` (as duas frases exatas acima); `avisa menor de 18 e idade desconhecida`; `ficha assinada não muda` (`status` assinada; `update(['respostas'=>[]])` → `toThrow(FichaTravada::class)`; `delete()` idem); `recepção só atende quando a clínica liga` (false, depois true; `aplica` sempre false); `traz alergias do cadastro`; `ignora resposta de pergunta inexistente`.
- [ ] **Step 2:** `--filter=FichaRegras` → FAIL
- [ ] **Step 3:** Implementar; o travamento fica em `Ficha::booted()` (`saving`/`deleting`, usando `getOriginal('status')`).
- [ ] **Step 4:** PASS
- [ ] **Step 5:** Commit `feat: regras das fichas`

### Task 3: Telas da anamnese

**Files:** Create: `Resources/Fichas/{FichaResource.php, Pages/{ListFichas,CreateFicha,Anamnese,VerFicha}.php}`, `Pacientes/RelationManagers/FichasRelationManager.php`, `Pages/ConfiguracaoFichas.php` + view · Modify: `PacienteResource.php`, `ProcedimentoResource.php` (Select "Ficha de anamnese"), `AtendimentoResource.php` (ação "Ficha") · Test: `tests/Feature/FichaTelasTest.php`, `PaineisTest.php`

**Interfaces — Consumes:** Task 2. **Produces:** `FichaResource` (`$slug = 'fichas'`, rótulo "Fichas de anamnese", grupo Atendimento); páginas `index '/'`, `create '/nova'` (aceita `?paciente=&atendimento=`), `view '/{record}'`, `anamnese '/{record}/anamnese'`; `canAccess()` = `PermissoesFicha::atende`.

- Nova ficha: paciente + modelo em cartões/`ToggleButtons`; com atendimento, o modelo do procedimento vem marcado. Salvar leva à anamnese.
- Anamnese: schema montado de `copia_modelo.perguntas`; `sim_nao` = `ToggleButtons` Sim/Não/Não sei com campo de detalhe quando Sim; opção (se houver) e "Produto que será usado (opcional)": nome, lote, validade. Cada mudança chama `salvarRespostas` (autossalvamento); alertas no topo; botão "Continuar para o termo". Fora de rascunho redireciona para `view`.
- Aba "Fichas" com contagem, "Nova ficha", e ação conforme a situação (Continuar, Registrar aplicação, PDF).
- `ConfiguracaoFichas` (`'configurar-fichas'`, só admin, grupo Administração), toggle "Recepção pode preencher a anamnese e colher a assinatura".

- [ ] **Step 1: Testes** — adicionar `/fichas`, `/fichas/nova`, `/configurar-fichas` ao dataset de `PaineisTest`; em `FichaTelasTest`: `recepção sem permissão recebe 403 em /fichas`; `com a opção ligada recebe 200`; `Livewire::test(Anamnese::class, ['record' => $f->id])->set('data.respostas.gestante.v', 'sim')` grava e gera alerta; `ficha de outra clínica dá 404`.
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** `--filter="FichaTelas|Paineis"` PASS
- [ ] **Step 5:** Commit `feat: telas de anamnese`

---

# Etapa 2 — Termo, assinatura e revogação

### Task 4: Termo na tela do paciente e assinatura

**Files:** Create: `TermoRenderizado.php`, `AssinaturaImagem.php`, `FichasController.php`, views `fichas/{layout,termo,devolver}` · Modify: `FichaFluxo.php`, `routes/web.php` (grupo `auth:web` + `DefinirContaAtual`) · Test: `tests/Feature/FichaAssinaturaTest.php`

**Interfaces — Produces:**
- `TermoRenderizado::de(Ficha $f): array{paciente: string, produto: ?string, imagem: ?string, profissional: string, revogacao: string}` — substitui `{opcao_descricao}`, `{procedimento}` (nome do modelo), `{data_assinatura}`; `produto` só com lote **e** validade e `termo_produto`.
- `AssinaturaImagem::salvar(string $dataUrl, int $contaId): string` — só `data:image/png;base64,`, ≤ 300 KB, 100–2000 px, com ao menos 200 pixels desenhados; disco `docs`, `assinaturas/{conta}/{aleatorio40}.png`; senão `FichaInvalida`.
- `FichaFluxo::selo(Ficha $f): string` — sha256 do conteúdo que o paciente lê (cópia, respostas, opção, produto).
- `FichaFluxo::assinar(Ficha $f, string $selo, array $aceites, string $dataUrl, User $conduzidaPor, ?string $ip, ?string $aparelho): Ficha` — em transação com `lockForUpdate`; exige rascunho, selo igual, todas as `sim_nao` respondidas, opção quando houver, `aceites['termo']` e `aceites['cuidados']` true; grava `aceites['imagem']` (false se ausente), `termos` renderizados dentro de `copia_modelo['texto_aceito']`, `hash` = sha256 do JSON canônico (chaves ordenadas) de selo + aceites + data ISO + sha256 da imagem; status Assinada; `activity('fichas')` só com ids.
- Rotas `fichas.termo` GET/POST `/fichas/{id}/termo-do-paciente` (throttle 30,1), `fichas.devolver`.

Tela: sem menu da equipe; título "{primeiro nome}, leia com calma antes de assinar"; texto integral; caixas "Li, entendi e autorizo o procedimento. Não escondi informações sobre minha saúde.", "Estou ciente das orientações e cuidados antes e depois.", "Opcional: autorizo o uso das minhas imagens…" (desmarcada, com o texto de imagem); canvas com Pointer Events, "Limpar", "Assinar e devolver à profissional" (desabilita ao enviar).

- [ ] **Step 1: Testes** (gerar PNG com GD no próprio teste)
  - `assina, trava e guarda o texto aceito` — status assinada, `hash` com 64 caracteres, arquivo no `Storage::fake('docs')`, `aceites.imagem` false.
  - `recusa quando as respostas mudaram depois que a tela abriu` — `FichaInvalida`, continua rascunho.
  - `segunda assinatura não sobrescreve` — `assinada_em` e caminho iguais.
  - `recusa quadro vazio, texto que não é PNG e imagem grande` (dataset), sem arquivo gravado.
  - `exige respostas, opção do bioestimulador e aceites`.
  - `mudar o modelo não altera ficha assinada`.
  - `frase do produto só aparece com lote e validade`.
  - POST HTTP: recepção sem permissão 403; outra clínica 404.
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** `--filter=FichaAssinatura` PASS
- [ ] **Step 5:** Commit `feat: termo de consentimento assinado na tela`

### Task 5: Revogação, nova versão e tela da ficha

**Files:** Create: `fichas/revogar.blade.php` · Modify: `FichaFluxo.php`, `FichasController.php`, `VerFicha.php`, `routes/web.php` · Test: `tests/Feature/FichaRevogacaoTest.php`

**Interfaces — Produces:** `FichaFluxo::revogar(Ficha $f, string $dataUrl, ?string $motivo, User $por): Ficha` (só Assinada); `FichaFluxo::novaVersao(Ficha $f, User $por): Ficha` (Assinada sem mapas, ou Revogada; nova em rascunho com a cópia **atual** do modelo, respostas aproveitadas, `versao_anterior_id`; a antiga Assinada vira Substituida, Revogada continua Revogada). Rota `fichas.revogar`.

`VerFicha`: resumo, alertas, respostas, aceites, e ações Continuar / Termo / Registrar aplicação / Corrigir (nova versão) / Revogar consentimento / PDF, visíveis conforme situação e permissão.

- [ ] **Step 1: Testes** — revogação preserva `assinada_em` e respostas e grava data, motivo e assinatura; rascunho e finalizada não revogam; nova versão pede nova assinatura (status rascunho, sem `assinada_em`); nova versão recusada quando há mapa; `VerFicha` abre (200) nas cinco situações.
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** PASS
- [ ] **Step 5:** Commit `feat: revogação e nova versão da ficha`

---

# Etapa 3 — Plano de tratamento

### Task 6: Mapa de aplicação com unidade, ficha e músculos

**Files:** Modify: `RostoAnatomico.php`, `MapaAplicacao.php`, `mapa-pontos.blade.php`, `MapaAplicacaoResource.php`, `MapasRelationManager.php`, `pdf/mapa-aplicacao.blade.php` · Test: `tests/Feature/MapaAplicacaoTest.php`

**Interfaces — Produces:**
- `RostoAnatomico::regioes(string $conjunto = 'padrao'): array`; `zonas`, `regiaoMaisProxima`, `tabela` e `svgCompleto` ganham o último parâmetro `string $conjunto = 'padrao'`.
- Conjunto `toxina`: 1 Frontal, 2 Corrugador, 3 Prócero, 4 Orbicular dos olhos, 5 Nariz, 6 Orbicular da boca, 7 Mentoniano, 8 Outras. Zonas frente `[1,100,50],[2,84,84],[2,116,84],[3,100,96],[4,52,100],[4,148,100],[5,100,122],[6,86,152],[6,114,152],[7,100,180]`; perfil `[1,84,66],[2,72,84],[3,66,96],[4,100,96],[5,70,118],[6,80,152],[7,82,182]`; "Outras" não tem zona, escolhe-se na lista.
- `sanearRastreio` mantém até **4** etiquetas, `plano` (por região, 60 car.), `volume` não existe (volume é o `u` dos pontos), `sessao` = `{regiao (120), frascos (0–50)}`.
- Mapa com `ficha_id`: salvar ou excluir só com a ficha Assinada, senão `FichaTravada`.
- A view aceita `viewData(['conjunto' => , 'unidade' => ])`: rótulos "U"/"mL", coluna "Plano de aplicação" quando mL, 4 etiquetas.
- `MapaAplicacaoResource`: total com a unidade do mapa; mapa com ficha abre pela ficha; `ultimoDoPaciente` considera só `unidade = 'U'` e `ficha_id` nulo.

- [ ] **Step 1: Testes** — os existentes continuam passando; `conjunto toxina numera pelos músculos` (`regiaoMaisProxima('f',100,180,'toxina') === 7`); `guarda quatro etiquetas e o plano por região`; `repetir ignora mapa em mL e de ficha`; `mapa de ficha finalizada ou revogada não grava`.
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** `--filter=MapaAplicacao` PASS
- [ ] **Step 5:** Commit `feat: mapa com músculos, volume e ligação à ficha`

### Task 7: Registrar a aplicação

**Files:** Create: `Resources/Fichas/Pages/Aplicacao.php`, view, `app/Domain/Fichas/EtiquetaImagem.php` · Modify: `FichaResource.php`, `FichaFluxo.php`, `FichasController.php`, rotas · Test: `tests/Feature/FichaAplicacaoTest.php`

**Interfaces — Produces:** `FichaFluxo::registrarAplicacao(Ficha $f, array $dados, User $por, ?int $sessao = null): MapaAplicacao` (cria ou atualiza o mapa da ficha/sessão; unidade e conjunto vêm da cópia); página `aplicacao '/{record}/aplicacao'` (sessão por `?sessao=N`); `EtiquetaImagem::preparar(string $bytes): string` (JPEG, lado maior ≤ 1000, mesmas recusas de `FotoPaciente::prepararJpeg`); rota autenticada `fichas.etiqueta` `/fichas/{id}/mapas/{mapa}/etiquetas/{n}` (n 1–4).

- Unidades: rosto, tabela por músculo e total; data, validade, volume de reconstituição (`diluente_ml`), unidades no frasco, lote, produto (lista do modelo com texto livre). Prefill de `produto_informado`.
- Volume: igual, em mL, plano e agulha/cânula por região, até 4 etiquetas com foto.
- Sessões: cartões 1..N (N = max(`sessoes_padrao`, registradas)), "Registrar" com data, região, nº de frascos/seringas, lote, validade, rosto; "+ Adicionar sessão"; "Agendar" leva a novo atendimento do paciente.
- Alertas sempre no topo. Só `PermissoesFicha::aplica`.

- [ ] **Step 1: Testes** — um mapa por ficha em unidades (salvar duas vezes não duplica); bioestimulador cria sessões 1 e 2 independentes com `unidade` `frasco`; rascunho e recepção recusados; etiqueta de outra clínica 404; os três tipos abrem a página (200).
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** PASS
- [ ] **Step 5:** Commit `feat: plano de tratamento na ficha`

### Task 8: Finalizar com assinatura do profissional

**Files:** Modify: `FichaFluxo.php`, `Aplicacao.php`, `VerFicha.php`, `EquipeResource.php` (campos Conselho e Nº de inscrição) · Create: campo de assinatura `resources/views/filament/forms/assinatura.blade.php` · Test: `tests/Feature/FichaFinalizacaoTest.php`

**Interfaces — Produces:** `FichaFluxo::finalizar(Ficha $f, User $por, string $dataUrl, string $conselho, string $numero): Ficha` — Assinada → Finalizada, em transação com `lockForUpdate`; exige `aplica`, conselho e número preenchidos e, se `tipo_plano != nenhum`, ao menos um mapa; guarda conselho na ficha e no usuário. Ação "Finalizar e assinar": mostra o termo do profissional, conselho preenchido do cadastro.

- [ ] **Step 1: Testes** — finaliza e copia conselho; sem aplicação recusa; recepção recusada; segunda finalização não altera `finalizada_em`; ficha finalizada não aceita revogar nem registrar.
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** PASS
- [ ] **Step 5:** Commit `feat: finalização da ficha`

---

# Etapa 4 — PDF, modelos e entrega

### Task 9: PDF

**Files:** Create: `resources/views/pdf/ficha.blade.php` · Modify: `FichasController.php`, rotas · Test: `tests/Feature/FichaPdfTest.php`

Rota `fichas.pdf` `/fichas/{id}/pdf`, com `GeraPdf`. Conteúdo, na ordem do mockup 8: clínica, paciente, alertas, anamnese, plano de tratamento (tabela por tipo + rostos com `svgCompleto` + etiquetas), texto aceito, aceites marcados, assinaturas (base64), conselho, bloco de revogação, código de verificação. Rascunho sai com texto atual e linhas em branco para assinar no papel. Substituída ou revogada leva faixa com a situação.

- [ ] **Step 1: Testes** (`Http::fake` do Gotenberg; testar também `view('pdf.ficha', …)->render()`) — assinada contém o texto aceito antigo mesmo após mudar o modelo, "Uso de imagem (opcional): não autorizado" e o hash; revogada mostra "Revogada"; os três tipos renderizam; outra clínica 404.
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** PASS
- [ ] **Step 5:** Commit `feat: PDF da ficha`

### Task 10: Modelos de ficha (administrador)

**Files:** Create: `Resources/FichaModelos/{FichaModeloResource.php, Pages/{List,Create,Edit}FichaModelo.php}` · Test: `tests/Feature/FichaModeloTelaTest.php`, `PaineisTest.php`

`$slug = 'modelos-de-ficha'`, grupo Cadastros, só admin. Abas: Perguntas (Repeater reordenável: texto, tipo, "Gera alerta"; `id` oculto gerado e estável), Plano (tipo, regiões, sessões, opções, produtos em `TagsInput`), Termos (cinco textos, com ajuda sobre os marcadores), Procedimentos (CheckboxList que grava `procedimentos.ficha_modelo_id`). Ação "Copiar" (sem `chave`, nome + " (cópia)"). Mudança de conteúdo soma 1 em `versao`. Não excluir: só desativar.

- [ ] **Step 1: Testes** — `/modelos-de-ficha` no `PaineisTest`; profissional recebe 403; salvar texto novo sobe a versão e não altera `copia_modelo` de ficha existente; copiar gera modelo independente; não liga procedimento de outra clínica.
- [ ] **Step 2:** FAIL · [ ] **Step 3:** Implementar · [ ] **Step 4:** PASS
- [ ] **Step 5:** Commit `feat: edição de modelos de ficha`

### Task 11: Ajuda, demonstração e conferência

**Files:** Modify: `resources/ajuda/manual-do-usuario.md`, `resources/ajuda/notas-da-versao.md` (`## 0.11.0 — dd/mm/aaaa` com a data do dia, no topo), `README.md`, `DemoClinicaSeeder.php` (procedimentos "Ácido hialurônico" e "Bioestimulador"), `navegacao-movel` não muda

- [ ] **Step 1:** Manual: seção "Fichas de anamnese" (nova ficha, anamnese, entregar o aparelho, assinatura, aplicação, finalizar, revogar, modelos, opção da recepção; dizer que a assinatura na tela não é certificado digital).
- [ ] **Step 2:** Notas 0.11.0, README (parágrafo do domínio) e seeder.
- [ ] **Step 3:** Suíte inteira → tudo PASS; `node node_modules/vite/bin/vite.js build` → sem erro; `docker compose exec app php artisan octane:reload`.
- [ ] **Step 4:** No navegador (`http://localhost:8100`, clínica de demonstração): uma ficha de cada tipo, do começo ao PDF, em largura de tablet; assinar com o ponteiro; conferir tema escuro.
- [ ] **Step 5:** Conferir `resources/fichas/termos/` contra o PDF original; buscar por "rennova" em `app resources database` → nenhum resultado. Commit `docs: v0.11.0 fichas de anamnese`

## Fora deste plano
Etapa 5 (assinar pelo portal), certificado ICP-Brasil, estoque por lote, leitura automática de etiqueta.
