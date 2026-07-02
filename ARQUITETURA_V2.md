# Arquitetura v2 — Agropecuária Maragogipe

> **Status:** proposta para revisão (antes de codificar)
> **Stack decidida:** Laravel 11 (PHP 8.2+) · MySQL 8 · PWA responsivo (Tailwind) · Hostinger
> **Banco:** novo, do zero — cadastro recomeça do início com validação na entrada
> **Data:** 2026-06-30

Este documento define o **modelo de dados corrigido**, os **enums**, as **regras de
negócio** e o **controle de acesso** da v2. O objetivo central é simples:

> **Tornar o erro de dados impossível de entrar — em vez de corrigível depois.**

O banco antigo acumulou 7 migrations de correção (espécie, pelagem, gestação) porque
o modelo permitia inconsistência. A v2 elimina essas classes de erro na origem.

---

## 1. As 3 correções de causa-raiz

| # | Problema no banco antigo | Correção na v2 | Erro que deixa de existir |
|---|---|---|---|
| 1 | `Pai`, `Mae`, `Reprodutor` = **texto livre** | **FK** `pai_id`, `mae_id`, `reprodutor_id` → `animais.id` | Nome digitado errado, homônimos, genealogia quebrada |
| 2 | `Especie` digitada/inferida por regex de nome | **Derivada** de `pai.especie × mae.especie` (Observer) | Espécie errada da cria — as migrations 007 e os 478+418 fixes |
| 3 | `AvoPaterno`, `AvoMaterno` = **texto livre duplicado** | **Eliminados** — avô = `pai.pai`, navegado pela FK | Avô inconsistente com o pai cadastrado |
| 4 | `IdadeAnos`, `FaixaEtaria`, `AnoNascimento` **gravados** (ficam velhos) | **Calculados na leitura** (accessors) a partir de `nascimento` | Idade desatualizada, faixa etária errada |
| 5 | `LocalAtual`, `Pelagem` = **texto livre** (12 locais, 56 pelagens com variações) | **Tabelas de referência** com FK | "RETIRO 1" vs "Retiro 1" vs "retiro1" |

**Princípio geral:** *single source of truth*. Cada fato é gravado **uma vez**, no seu
lugar canônico. Tudo o que dá pra calcular, é calculado — nunca duplicado.

---

## 2. Diagrama de entidades

```
users ──< audits                          (auth + auditoria — pacotes)
  │
  └──< (criado_por em todas as tabelas de fato)

animais (auto-referente: pai_id, mae_id)
  │  ├── especie  ← DERIVADA de pai×mae
  │  ├── local_id ───────────────> locais
  │  └── pelagem_id ─────────────> pelagens
  │
  ├──< reproducoes   (matriz_id → animais, reprodutor_id → animais, temporada_id → temporadas)
  ├──< ocorrencias   (animal_id → animais)
  ├──< vendas        (animal_id → animais)
  └──< domas         (animal_id → animais)   ← extraído de Dim_Animal

temporadas ──< reproducoes

resumo_temporada  → NÃO é tabela: é query agregada com cache (volume pequeno)
```

**Decisão:** `resumo_temporada` deixa de ser tabela materializada. Com algumas centenas
de animais e 10–15 usuários, a agregação roda em milissegundos; mantê-la como tabela só
recria o problema de "cache que fica velho". Vira uma query + cache de 5 min se necessário.

---

## 3. Enums (fonte única de verdade)

Definidos como **PHP Enums** (`app/Enums/`), usados em validação, casts e na UI.
Nada de string solta espalhada pelo código.

```php
enum Especie: string {
    case Equino  = 'Equino';
    case Asinino = 'Asinino';
    case Muar    = 'Muar';

    // Regra de cruzamento — única fonte da derivação de espécie
    public static function daCria(Especie $pai, Especie $mae): Especie {
        return match (true) {
            $pai === self::Equino  && $mae === self::Equino  => self::Equino,
            $pai === self::Asinino && $mae === self::Asinino => self::Asinino,
            default                                          => self::Muar, // cruzamento misto
        };
    }
}

enum Sexo: string      { case M = 'M'; case F = 'F'; }

enum Situacao: string {
    case Plantel = 'Ativo/Plantel';
    case Inativo = 'Inativo';
    case Vendido = 'Vendido';
    case Morto   = 'Morto';
}

enum DiagnosticoGestacao: string {
    case Prenhe = 'P';
    case Vazia  = 'V';
    case NaoDiag = 'ND';
}

enum TipoOcorrencia: string {
    case Aborto      = 'Aborto';
    case Natimorto   = 'Natimorto';
    case Morte       = 'Morte';
    case MorteProduto = 'Morte Produto';
    case MorteMatriz = 'Morte Matriz';
    case Venda       = 'Venda';
    case Doma        = 'Doma';
}

enum Perfil: string { case Admin = 'admin'; case Gestor = 'gestor'; case Viewer = 'viewer'; }
```

**Faixa etária** não é enum gravado — é um **accessor calculado** a partir da idade
(ver §5).

---

## 4. Schema — migrations Laravel

### 4.1 `animais` (era `Dim_Animal`)

```php
Schema::create('animais', function (Blueprint $t) {
    $t->id();
    $t->string('nome', 120);
    $t->string('numero', 30)->nullable();      // número de campo interno
    $t->string('registro', 60)->nullable();    // registro oficial

    // Espécie é DERIVADA quando há pai e mãe; editável só quando faltam (animal importado)
    $t->enum('especie', ['Equino','Asinino','Muar']);
    $t->boolean('especie_travada')->default(false); // true = definida manualmente (sem pais no sistema)

    $t->enum('sexo', ['M','F']);
    $t->date('nascimento')->nullable();
    $t->enum('situacao', ['Ativo/Plantel','Inativo','Vendido','Morto'])->default('Ativo/Plantel');

    // Genealogia por FK (auto-referente) — o coração da v2
    $t->foreignId('pai_id')->nullable()->constrained('animais')->nullOnDelete();
    $t->foreignId('mae_id')->nullable()->constrained('animais')->nullOnDelete();
    // Quando o pai/mãe NÃO está no sistema (animal comprado), guarda o texto + procedência:
    $t->string('pai_externo', 120)->nullable();
    $t->string('mae_externo', 120)->nullable();
    $t->string('procedencia', 120)->nullable();         // origem/fazenda
    $t->string('procedencia_materna', 120)->nullable();

    // Referências normalizadas
    $t->foreignId('local_id')->nullable()->constrained('locais')->nullOnDelete();
    $t->foreignId('pelagem_id')->nullable()->constrained('pelagens')->nullOnDelete();

    $t->string('grau_sangue', 40)->nullable();
    $t->string('classificacao', 60)->nullable();
    $t->text('caracteristicas')->nullable();
    $t->boolean('sugestao_venda')->default(false);
    $t->boolean('apto_estacao')->default(true);
    $t->string('foto_path')->nullable();

    $t->foreignId('criado_por')->nullable()->constrained('users');
    $t->timestamps();
    $t->softDeletes();   // nunca apaga de verdade — preserva genealogia

    $t->index('nome');
    $t->index('especie');
    $t->index('situacao');
    $t->fullText(['nome','registro','numero']);
});
```

**Campos do banco antigo que foram REMOVIDOS e por quê:**

| Removido | Motivo |
|---|---|
| `AvoPaterno`, `AvoMaterno` | Derivados: `animal.pai.pai` e `animal.mae.pai` via FK |
| `MaeNumero` | Vem de `animal.mae.numero` |
| `AnoNascimento` | Accessor: `nascimento->year` |
| `IdadeAnos`, `FaixaEtaria` | Accessors calculados (§5) — nunca ficam velhos |
| `DiasDomaVenda` | Calculado quando precisar |
| `Domador`, `DataDoma`, `LocalDoma`, `ClassifDoma` | Movidos para tabela `domas` (1 animal pode ter histórico) |
| `Vendido`, `DataVenda`, `LocalVenda`, `ValorVenda` | Movidos para tabela `vendas` |
| `DataMorte`, `CausaMorte` | Movidos para `ocorrencias` (tipo=Morte) |
| `Status` | Redundante com `situacao` |

### 4.2 `locais` e `pelagens` (novas — referência)

```php
Schema::create('locais', function (Blueprint $t) {        // retiros/localidades — 12 hoje
    $t->id(); $t->string('nome', 80)->unique(); $t->timestamps();
});
Schema::create('pelagens', function (Blueprint $t) {      // ~56 hoje, com variações a unificar
    $t->id();
    $t->string('nome', 80)->unique();
    $t->enum('especie', ['Equino','Asinino','Muar'])->nullable(); // pelagem válida por espécie
    $t->timestamps();
});
```

### 4.3 `temporadas` (era `Dim_Temporada`)

```php
Schema::create('temporadas', function (Blueprint $t) {
    $t->id();
    $t->string('nome', 20);                     // '2024/2025'
    $t->enum('especie', ['Equino','Asinino','Muar']);
    $t->date('data_inicio')->nullable();
    $t->date('data_fim')->nullable();
    $t->boolean('ativa')->default(true);
    $t->timestamps();
    $t->unique(['nome','especie']);
});
```

### 4.4 `reproducoes` (era `Fato_Reproducao`)

```php
Schema::create('reproducoes', function (Blueprint $t) {
    $t->id();
    $t->foreignId('temporada_id')->constrained('temporadas');
    $t->foreignId('matriz_id')->constrained('animais');           // FK, não texto
    $t->foreignId('reprodutor_id')->nullable()->constrained('animais'); // FK, não texto!
    $t->string('reprodutor_externo', 120)->nullable();            // se reprodutor não está no sistema

    $t->date('data_cobertura')->nullable();
    $t->enum('diagnostico_gestacao', ['P','V','ND'])->default('ND');
    $t->string('resultado', 40)->nullable();
    $t->date('prev_parto')->nullable();
    $t->date('data_parto')->nullable();

    // Cria — se nascer, vira um registro em `animais` ligado por cria_id
    $t->foreignId('cria_id')->nullable()->constrained('animais')->nullOnDelete();
    $t->enum('sexo_cria', ['M','F'])->nullable();
    $t->foreignId('pelagem_cria_id')->nullable()->constrained('pelagens')->nullOnDelete();
    $t->string('grau_sangue', 40)->nullable();
    $t->string('grau_sangue_cria', 40)->nullable();
    // gestacao_dias: NÃO gravado — accessor (data_parto - data_cobertura)
    $t->text('nota_rodape')->nullable();

    $t->foreignId('criado_por')->nullable()->constrained('users');
    $t->timestamps();

    $t->index('matriz_id'); $t->index('reprodutor_id');
});
```

**Ganho:** a função `coberturasComoReprodutor()` antiga (que fazia JOIN por nome com regex
e `COALESCE` para achar filhos) some — vira `$reprodutor->coberturas` pela FK.

### 4.5 `ocorrencias`, `vendas`, `domas`

```php
Schema::create('ocorrencias', function (Blueprint $t) {
    $t->id();
    $t->foreignId('animal_id')->constrained('animais');
    $t->foreignId('temporada_id')->nullable()->constrained('temporadas');
    $t->enum('tipo', ['Aborto','Natimorto','Morte','Morte Produto','Morte Matriz','Venda','Doma']);
    $t->date('data')->nullable();
    $t->text('descricao')->nullable();
    $t->foreignId('criado_por')->nullable()->constrained('users');
    $t->timestamps();
    $t->index('tipo');
});

Schema::create('vendas', function (Blueprint $t) {
    $t->id();
    $t->foreignId('animal_id')->constrained('animais');
    $t->decimal('valor', 12, 2)->nullable();
    $t->date('data')->nullable();
    $t->string('comprador', 120)->nullable();
    $t->text('observacao')->nullable();
    $t->foreignId('criado_por')->nullable()->constrained('users');
    $t->timestamps();
});

Schema::create('domas', function (Blueprint $t) {
    $t->id();
    $t->foreignId('animal_id')->constrained('animais');
    $t->string('domador', 120)->nullable();
    $t->date('data')->nullable();
    $t->foreignId('local_id')->nullable()->constrained('locais');
    $t->string('classificacao', 60)->nullable();
    $t->timestamps();
});
```

### 4.6 `users` + auditoria + RBAC

- `users`: padrão do Laravel Breeze (`name`, `email`, `password` com bcrypt) + 2FA via Fortify.
- **RBAC**: pacote `spatie/laravel-permission` → roles `admin`/`gestor`/`viewer`.
- **Auditoria**: pacote `owen-it/laravel-auditing` cria a tabela `audits` (quem, o quê,
  antes/depois, IP) automaticamente nos models marcados.

---

## 5. Regras de negócio (codificadas, não documentadas)

Todas vivem em **Model Observers** e **Form Requests** — o banco nunca aceita o estado inválido.

### 5.1 Espécie derivada (AnimalObserver)
```php
// Ao salvar um animal com pai_id E mae_id, a espécie é recalculada e o usuário não digita.
public function saving(Animal $a): void {
    if ($a->pai_id && $a->mae_id) {
        $a->especie = Especie::daCria($a->pai->especie, $a->mae->especie);
        $a->especie_travada = false;
    } else {
        $a->especie_travada = true; // importado: admin define manualmente
    }
}
```
> Efeito: as migrations 007 + os 478/418 fixes nunca mais precisam existir.

### 5.2 Validação de genealogia (Form Request)
```php
'pai_id' => ['nullable','exists:animais,id', new ESexo('M')],   // pai tem de ser macho
'mae_id' => ['nullable','exists:animais,id', new ESexo('F')],   // mãe tem de ser fêmea
'mae_id' => ['different:pai_id'],                                // não pode ser o mesmo
// + regra: nascimento da cria > nascimento de cada genitor
```

### 5.3 Accessors calculados (single source of truth = `nascimento`)
```php
protected function idadeAnos(): Attribute =>
    Attribute::get(fn() => $this->nascimento?->diffInYears(now()));

protected function faixaEtaria(): Attribute =>
    Attribute::get(fn() => match (true) {
        $this->idade_anos === null => null,
        $this->idade_anos < 1  => '0-1 (Potro)',
        $this->idade_anos < 3  => '1-3 (Jovem)',
        $this->idade_anos < 8  => '3-8 (Adulto)',
        $this->idade_anos < 15 => '8-15 (Maduro)',
        default                => '15+ (Idoso)',
    });

// Avós — navegando a FK, nunca digitados
public function avoPaterno() { return $this->pai?->pai; }
public function avoMaterno() { return $this->mae?->pai; }
```

### 5.4 Gestação (accessor em Reproducao)
```php
protected function gestacaoDias(): Attribute => Attribute::get(fn() =>
    $this->data_cobertura && $this->data_parto
        ? $this->data_cobertura->diffInDays($this->data_parto) : null);
// Na entrada: aviso (não bloqueio) se cair fora de 250–400 dias — biologicamente improvável.
```

---

## 6. Controle de acesso (RBAC)

| Ação | admin | gestor | viewer |
|---|:--:|:--:|:--:|
| Ver dashboard / fichas / buscar | ✅ | ✅ | ✅ |
| Cadastrar/editar animal, reprodução, ocorrência | ✅ | ✅ | ❌ |
| Criar temporada | ✅ | ✅ | ❌ |
| Gerenciar usuários | ✅ | ❌ | ❌ |
| Ver auditoria | ✅ | ❌ | ❌ |
| Exportar dados | ✅ | ✅ | ❌ |

`viewer` é o perfil seguro padrão. 2FA obrigatório para `admin`.

---

## 7. Ordem de cadastro (evita FK órfã)

Como genealogia agora é FK, a ordem importa. Recomendado:

1. **Referências:** `locais` (12) e `pelagens` (unificar as ~56 do banco antigo, removendo variações).
2. **Animais-raiz:** reprodutores e matrizes mais antigos (sem pais no sistema → `especie_travada`).
3. **Descendentes:** crias, do mais velho ao mais novo — aí o pai/mãe sempre já existe e a espécie deriva sozinha.
4. **Temporadas** e depois **reproduções/ocorrências/vendas**.

> Dica de produtividade: na tela de cadastro de cria, campos Pai/Mãe são **busca-e-seleciona**
> (autocomplete sobre `animais`), gravando o `id`. Nunca texto digitado.

---

## 8. PWA (PC + celular)

- **Tailwind** (responsivo desde o 1º layout), migrando a identidade visual do `style.css`
  atual (azul-marinho + verde-limão).
- `manifest.json` + service worker → instalável na tela inicial do celular.
- Tabelas viram cards em telas estreitas; busca e cadastro pensados para o dedo (touch).

---

## 9. Estrutura de pastas (Laravel)

```
maragogipe-v2/
├── app/
│   ├── Enums/            (Especie, Sexo, Situacao, ...)
│   ├── Models/           (Animal, Reproducao, Ocorrencia, Venda, Doma, Temporada, ...)
│   ├── Observers/        (AnimalObserver — espécie derivada)
│   ├── Http/
│   │   ├── Controllers/
│   │   └── Requests/     (validação — AnimalRequest, ReproducaoRequest, ...)
│   ├── Policies/         (RBAC)
│   └── Rules/            (ESexo, NascimentoAposGenitor)
├── database/
│   ├── migrations/       (schema versionado de verdade)
│   └── seeders/          (locais, pelagens, usuário admin inicial)
├── resources/views/      (Blade + Tailwind)
├── tests/                (Pest — regras críticas)
└── public/               (document_root na Hostinger)
```

---

## 10. Checklist do que muda vs. o plano antigo

- [x] Genealogia: texto → **FK** (`pai_id`, `mae_id`, `reprodutor_id`, `cria_id`)
- [x] Avós: **eliminados** (derivados)
- [x] Espécie: **derivada** por Observer, não digitada
- [x] Idade/faixa/ano: **accessors**, não gravados
- [x] Local/pelagem: **tabelas de referência**
- [x] Doma/venda/morte: **tabelas próprias**, fora de `animais`
- [x] `resumo_temporada`: **query agregada**, não tabela cache
- [x] MVC à mão → **Laravel** (auth, CSRF, ORM, migrations, RBAC, auditoria prontos)
- [x] SQLite local → **MySQL 8** na Hostinger
- [x] Sem testes → **Pest** nas regras críticas
- [x] `soft deletes` em `animais` (nunca quebra genealogia)

---

## 11. Pontos para você revisar e decidir

1. **Pelagem por espécie:** vale travar pelagem válida por espécie (ex: "tordilho" só equino)?
   Tenho dados das 56 atuais para montar a lista de referência limpa.
2. **`grau_sangue`:** manter como texto livre ou virar enum/tabela? Quais valores existem?
3. **Reprodutor externo:** confirma que existem reprodutores usados que **não** são animais
   da fazenda (sêmen importado, etc.)? Isso justifica o campo `reprodutor_externo`.
4. **Multi-fazenda no futuro?** Se um dia houver outra propriedade, adiciono `fazenda_id`
   agora (barato) em vez de refatorar depois. Hoje é single-tenant.
5. **Histórico antigo:** confirmado começar 100% do zero. O `maragogipe.db` atual fica
   guardado como referência só-leitura durante a digitação.

> Revise as seções 1, 4 e 5 com atenção — são o núcleo. Quando aprovar (ou ajustar os
> pontos do §11), avançamos para a Fase 0 (scaffold do Laravel + migrations).
