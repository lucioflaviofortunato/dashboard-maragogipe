# Plano de Migração — Agropecuária Maragogipe
## PHP 8.2 + MySQL 8 · Hostinger · 10–15 usuários simultâneos

---

## 1. Diagnóstico do sistema atual

| Item | Situação atual | Problema |
|---|---|---|
| Banco | SQLite (arquivo local) | Sem controle de concorrência, sem usuários |
| Autenticação | Nenhuma | Qualquer um com a URL acessa tudo |
| Arquitetura | Monolítica (1 arquivo PHP) | Sem separação de camadas, difícil manter |
| Segurança | `filtroTemp()` usa `db()->quote()` em string interpolada — **SQL Injection potencial** | Crítico |
| Sessão | Não existe | — |
| Logs | Não existe | Sem rastreabilidade |
| Deploy | Manual | Sem versionamento de banco |

---

## 2. Banco de dados — MySQL 8 (esquema proposto)

### 2.1 Diagrama de entidades

```
usuarios ─────────────── sessoes
    │                       │
    └──── audit_log ────────┘
    
dim_animal ──────── fato_reproducao
    │                    │
    │               fato_ocorrencias
    │
dim_temporada ──── resumo_temporada
    │
fato_vendas
```

### 2.2 DDL completo

```sql
-- ============================================================
-- SCHEMA: maragogipe
-- MySQL 8.0+  |  utf8mb4_unicode_ci
-- ============================================================

CREATE DATABASE IF NOT EXISTS maragogipe
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE maragogipe;

-- ── USUÁRIOS ─────────────────────────────────────────────────
CREATE TABLE usuarios (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome          VARCHAR(120)  NOT NULL,
    email         VARCHAR(180)  NOT NULL UNIQUE,
    senha_hash    VARCHAR(255)  NOT NULL,          -- password_hash() bcrypt
    perfil        ENUM('admin','gestor','viewer') NOT NULL DEFAULT 'viewer',
    ativo         TINYINT(1)   NOT NULL DEFAULT 1,
    token_reset   VARCHAR(100)  NULL,              -- recuperação de senha
    token_expira  DATETIME      NULL,
    dois_fatores  TINYINT(1)   NOT NULL DEFAULT 0,
    totp_secret   VARCHAR(64)   NULL,              -- Google Authenticator
    criado_em     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_email (email)
) ENGINE=InnoDB;

-- ── SESSÕES (substituem session_start nativo para multi-servidor) ──
CREATE TABLE sessoes (
    id            VARCHAR(128)  NOT NULL PRIMARY KEY,  -- session_id
    usuario_id    INT UNSIGNED  NOT NULL,
    ip            VARCHAR(45)   NOT NULL,
    user_agent    VARCHAR(512)  NOT NULL,
    payload       MEDIUMTEXT    NOT NULL,
    expires_at    DATETIME      NOT NULL,
    criado_em     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX idx_expires (expires_at)
) ENGINE=InnoDB;

-- ── AUDIT LOG ────────────────────────────────────────────────
CREATE TABLE audit_log (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id    INT UNSIGNED  NULL,
    acao          VARCHAR(60)   NOT NULL,   -- 'login', 'update_animal', etc.
    tabela        VARCHAR(60)   NULL,
    registro_id   VARCHAR(40)   NULL,
    dados_antes   JSON          NULL,
    dados_depois  JSON          NULL,
    ip            VARCHAR(45)   NOT NULL,
    criado_em     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_usuario (usuario_id),
    INDEX idx_acao    (acao),
    INDEX idx_criado  (criado_em)
) ENGINE=InnoDB;

-- ── DIM ANIMAL ───────────────────────────────────────────────
CREATE TABLE dim_animal (
    animal_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nome            VARCHAR(120) NOT NULL,
    numero          VARCHAR(30)  NULL,
    registro        VARCHAR(60)  NULL,
    especie         ENUM('Equino','Asinino','Muar') NOT NULL,
    sexo            ENUM('M','F') NOT NULL,
    pelagem         VARCHAR(80)  NULL,
    nascimento      DATE         NULL,
    ano_nascimento  YEAR         NULL,
    idade_anos      DECIMAL(4,1) NULL,
    situacao        ENUM('Ativo/Plantel','Inativo','Vendido','Morto') NOT NULL DEFAULT 'Ativo/Plantel',
    local_atual     VARCHAR(80)  NULL,
    pai             VARCHAR(120) NULL,
    mae             VARCHAR(120) NULL,
    avo_paterno     VARCHAR(120) NULL,
    avo_materno     VARCHAR(120) NULL,
    grau_sangue     VARCHAR(40)  NULL,
    caracteristicas TEXT         NULL,
    sugestao_venda  TINYINT(1)  NOT NULL DEFAULT 0,
    apto_estacao    TINYINT(1)  NOT NULL DEFAULT 1,
    criado_em       DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_nome      (nome),
    INDEX idx_especie   (especie),
    INDEX idx_situacao  (situacao),
    INDEX idx_local     (local_atual),
    FULLTEXT idx_ft     (nome, registro, numero)
) ENGINE=InnoDB;

-- ── DIM TEMPORADA ─────────────────────────────────────────────
CREATE TABLE dim_temporada (
    temporada_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    temporada     VARCHAR(20)  NOT NULL,
    especie       ENUM('Equino','Asinino','Muar') NOT NULL,
    data_inicio   DATE         NULL,
    data_fim      DATE         NULL,
    ativa         TINYINT(1)  NOT NULL DEFAULT 1,
    criado_em     DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_temp_esp (temporada, especie),
    INDEX idx_ativa (ativa)
) ENGINE=InnoDB;

-- ── FATO REPRODUÇÃO ──────────────────────────────────────────
CREATE TABLE fato_reproducao (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    temporada_id        INT UNSIGNED  NOT NULL,
    temporada           VARCHAR(20)   NOT NULL,   -- desnormalizado p/ filtros rápidos
    matriz_id           INT UNSIGNED  NOT NULL,
    matriz_nome         VARCHAR(120)  NOT NULL,
    matriz_numero       VARCHAR(30)   NULL,
    matriz_registro     VARCHAR(60)   NULL,
    pelagem_matriz      VARCHAR(80)   NULL,
    especie             ENUM('Equino','Asinino','Muar') NOT NULL,
    reprodutor          VARCHAR(120)  NULL,
    data_cobertura      DATE          NULL,
    diagnostico_gestacao ENUM('P','V','ND','A','N') NOT NULL DEFAULT 'ND',
    resultado           VARCHAR(40)   NULL,
    prev_parto          DATE          NULL,
    data_parto          DATE          NULL,
    sexo_cria           ENUM('M','F') NULL,
    pelagem_cria        VARCHAR(80)   NULL,
    grau_sangue         VARCHAR(40)   NULL,
    grau_sangue_cria    VARCHAR(40)   NULL,
    gestacao_dias       SMALLINT      NULL,
    nota_rodape         TEXT          NULL,
    criado_em           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                     ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (temporada_id) REFERENCES dim_temporada(temporada_id),
    FOREIGN KEY (matriz_id)    REFERENCES dim_animal(animal_id),
    INDEX idx_temporada  (temporada),
    INDEX idx_matriz     (matriz_id),
    INDEX idx_reprodutor (reprodutor),
    INDEX idx_dg         (diagnostico_gestacao),
    UNIQUE KEY uk_matriz_temp_rep (matriz_id, temporada, reprodutor(80))
) ENGINE=InnoDB;

-- ── FATO OCORRÊNCIAS ─────────────────────────────────────────
CREATE TABLE fato_ocorrencias (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    animal_id        INT UNSIGNED  NOT NULL,
    animal_nome      VARCHAR(120)  NOT NULL,
    especie          ENUM('Equino','Asinino','Muar') NOT NULL,
    temporada        VARCHAR(20)   NULL,
    tipo_ocorrencia  VARCHAR(60)   NOT NULL,
    data_ocorrencia  DATE          NULL,
    descricao        TEXT          NULL,
    origem           VARCHAR(80)   NULL,
    criado_em        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (animal_id) REFERENCES dim_animal(animal_id),
    INDEX idx_animal     (animal_id),
    INDEX idx_tipo       (tipo_ocorrencia),
    INDEX idx_temporada  (temporada)
) ENGINE=InnoDB;

-- ── FATO VENDAS ──────────────────────────────────────────────
CREATE TABLE fato_vendas (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    animal_id   INT UNSIGNED  NOT NULL,
    temporada   VARCHAR(20)   NULL,
    valor       DECIMAL(12,2) NULL,
    data_venda  DATE          NULL,
    comprador   VARCHAR(120)  NULL,
    observacao  TEXT          NULL,
    criado_em   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (animal_id) REFERENCES dim_animal(animal_id),
    INDEX idx_animal (animal_id)
) ENGINE=InnoDB;

-- ── RESUMO TEMPORADA (view materializada / tabela de cache) ──
CREATE TABLE resumo_temporada (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    temporada      VARCHAR(20)   NOT NULL,
    especie        ENUM('Equino','Asinino','Muar') NOT NULL,
    matrizes       SMALLINT      NULL,
    coberturas     SMALLINT      NULL,
    partos         SMALLINT      NULL,
    taxa_prenhez   DECIMAL(5,2)  NULL,
    atualizado_em  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_temp_esp (temporada, especie)
) ENGINE=InnoDB;
```

---

## 3. Estrutura de diretórios (PHP 8.2 + MVC light)

```
maragogipe/
├── public/                     ← document_root da Hostinger
│   ├── index.php               ← front controller
│   ├── .htaccess               ← rewrite + segurança
│   ├── assets/
│   │   ├── css/
│   │   │   └── app.css
│   │   └── js/
│   │       └── app.js
│   └── logo.png
│
├── src/
│   ├── Config/
│   │   ├── database.php        ← credenciais via .env
│   │   └── app.php
│   ├── Core/
│   │   ├── DB.php              ← singleton PDO MySQL
│   │   ├── Router.php
│   │   ├── Request.php
│   │   ├── Response.php
│   │   ├── Session.php         ← sessão em banco
│   │   ├── Auth.php            ← login / logout / TOTP
│   │   ├── Csrf.php            ← token CSRF
│   │   └── AuditLog.php
│   ├── Middleware/
│   │   ├── AuthMiddleware.php
│   │   ├── CsrfMiddleware.php
│   │   └── RateLimitMiddleware.php
│   ├── Controllers/
│   │   ├── AuthController.php
│   │   ├── DashboardController.php
│   │   ├── AnimalController.php
│   │   ├── ReproducaoController.php
│   │   └── TemporadaController.php
│   ├── Models/
│   │   ├── Animal.php
│   │   ├── Reproducao.php
│   │   ├── Ocorrencia.php
│   │   ├── Temporada.php
│   │   └── Usuario.php
│   └── Views/
│       ├── layout.php
│       ├── auth/
│       │   ├── login.php
│       │   ├── recuperar.php
│       │   └── totp.php
│       ├── dashboard/
│       │   └── index.php
│       ├── animal/
│       │   ├── lista.php
│       │   ├── form.php
│       │   └── perfil.php
│       └── reproducao/
│           ├── estacao.php
│           └── nova_temporada.php
│
├── migrations/
│   ├── 001_schema_inicial.sql
│   └── 002_dados_migracao_sqlite.php
│
├── scripts/
│   └── migrate_sqlite_to_mysql.php
│
├── .env                        ← NUNCA commitar
├── .env.example
├── .htaccess                   ← redireciona tudo para public/
└── composer.json
```

---

## 4. Segurança — camadas implementadas

### 4.1 Autenticação e sessão

```php
// src/Core/Auth.php (esboço)
class Auth
{
    public static function login(string $email, string $senha): bool
    {
        $usuario = Usuario::porEmail($email);
        if (!$usuario || !password_verify($senha, $usuario['senha_hash'])) {
            AuditLog::registrar('login_falhou', ip: $_SERVER['REMOTE_ADDR']);
            return false;
        }
        if (!$usuario['ativo']) return false;

        // Regenera session ID ao autenticar (session fixation prevention)
        session_regenerate_id(true);

        $_SESSION['uid']     = $usuario['id'];
        $_SESSION['perfil']  = $usuario['perfil'];
        $_SESSION['ip']      = $_SERVER['REMOTE_ADDR'];
        $_SESSION['ua']      = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $_SESSION['expires'] = time() + 7200;   // 2 h

        if ($usuario['dois_fatores']) {
            $_SESSION['totp_pendente'] = true;
        }

        AuditLog::registrar('login_ok', usuarioId: $usuario['id']);
        return true;
    }

    public static function verificarTotp(string $codigo): bool
    {
        // usa biblioteca OTPHP ou GoogleAuthenticator
        // ...
    }

    public static function usuario(): ?array
    {
        if (!isset($_SESSION['uid'])) return null;
        if ($_SESSION['ip'] !== $_SERVER['REMOTE_ADDR']) {
            self::logout(); return null;   // session hijacking prevention
        }
        if (time() > $_SESSION['expires']) {
            self::logout(); return null;
        }
        return ['id' => $_SESSION['uid'], 'perfil' => $_SESSION['perfil']];
    }
}
```

### 4.2 CSRF

```php
// src/Core/Csrf.php
class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function validar(string $token): bool
    {
        return isset($_SESSION['csrf'])
            && hash_equals($_SESSION['csrf'], $token);
    }
}

// Em todo formulário:
// <input type="hidden" name="_csrf" value="<?= Csrf::token() ?>">
```

### 4.3 Rate limiting (login brute-force)

```php
// src/Middleware/RateLimitMiddleware.php
class RateLimitMiddleware
{
    // Usa APCu ou tabela MySQL "rate_limit"
    // Bloqueia IP após 5 tentativas em 10 minutos
    public static function verificarLogin(string $ip): void
    {
        $key   = 'rl_login_' . md5($ip);
        $count = apcu_fetch($key) ?: 0;
        if ($count >= 5) {
            http_response_code(429);
            die('Muitas tentativas. Aguarde 10 minutos.');
        }
        apcu_store($key, $count + 1, 600);
    }
}
```

### 4.4 Prepared statements (eliminar SQL Injection)

**Problema atual:** `filtroTemp()` em [db.php:22](db.php:22) usa interpolação de string.

**Solução:**
```php
// ERRADO (atual)
function filtroTemp($est, $col = 'Temporada') {
    return ($est && $est !== 'todas') ? " AND $col = " . db()->quote($est) : "";
}

// CERTO (novo)
function buildFiltroTemp(?string $est): array
{
    if ($est && $est !== 'todas') {
        return ['sql' => ' AND temporada = ?', 'params' => [$est]];
    }
    return ['sql' => '', 'params' => []];
}
```

### 4.5 Headers de segurança (.htaccess)

```apache
# public/.htaccess
Options -Indexes
ServerSignature Off

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [QSA,L]
</IfModule>

<IfModule mod_headers.c>
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "DENY"
    Header always set X-XSS-Protection "1; mode=block"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    Header always set Permissions-Policy "geolocation=(), microphone=(), camera=()"
    Header always set Content-Security-Policy "default-src 'self'; script-src 'self' 'nonce-{NONCE}'; style-src 'self' 'nonce-{NONCE}'; img-src 'self' data:; font-src 'self'"
    Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"
</IfModule>

# Bloquear acesso a arquivos sensíveis
<FilesMatch "\.(env|sql|log|json|lock|md)$">
    Require all denied
</FilesMatch>
```

### 4.6 Variáveis de ambiente (.env)

```dotenv
# .env  — NUNCA versionar este arquivo
APP_ENV=production
APP_SECRET=gere_com_random_bytes_32

DB_HOST=localhost
DB_NAME=u123456_maragogipe
DB_USER=u123456_app
DB_PASS=SenhaForte!2024
DB_CHARSET=utf8mb4

SESSION_LIFETIME=7200
MAIL_HOST=smtp.hostinger.com
MAIL_USER=noreply@seudominio.com.br
MAIL_PASS=SenhaMail
MAIL_PORT=587
```

---

## 5. Camadas da aplicação

### 5.1 Front Controller (public/index.php)

```php
<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

(new \Dotenv\Dotenv(dirname(__DIR__)))->load();

session_name('MRGID');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => true,     // HTTPS obrigatório
    'httponly' => true,     // sem acesso JS ao cookie
    'samesite' => 'Strict',
]);
session_start();

$router = new \App\Core\Router();
$router->despachar();
```

### 5.2 Model (exemplo — Animal.php)

```php
<?php
namespace App\Models;

use App\Core\DB;

class Animal
{
    public static function buscar(string $termo, int $limite = 60): array
    {
        return DB::rows(
            "SELECT animal_id, nome, especie, sexo, idade_anos, situacao, local_atual, registro
             FROM dim_animal
             WHERE MATCH(nome, registro, numero) AGAINST(? IN BOOLEAN MODE)
             LIMIT ?",
            [$termo . '*', $limite]
        );
    }

    public static function porId(int $id): ?array
    {
        return DB::row(
            "SELECT * FROM dim_animal WHERE animal_id = ? LIMIT 1",
            [$id]
        ) ?: null;
    }

    public static function salvar(array $dados, ?int $id = null): int
    {
        // INSERT ou UPDATE com validação de campos permitidos
        $campos = ['nome','especie','sexo','pelagem','nascimento','situacao','local_atual',...];
        $dados  = array_intersect_key($dados, array_flip($campos)); // whitelist
        // ...
    }
}
```

### 5.3 Controller (AuthController.php)

```php
<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Middleware\RateLimitMiddleware;

class AuthController
{
    public function loginForm(): void
    {
        include __DIR__ . '/../Views/auth/login.php';
    }

    public function loginPost(): void
    {
        Csrf::validarOuAbortar($_POST['_csrf'] ?? '');
        RateLimitMiddleware::verificarLogin($_SERVER['REMOTE_ADDR']);

        $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
        $senha = $_POST['senha'] ?? '';

        if (Auth::login($email, $senha)) {
            header('Location: /dashboard');
        } else {
            header('Location: /login?erro=1');
        }
        exit;
    }

    public function recuperarSenha(): void
    {
        // Gera token aleatório, salva em usuarios.token_reset,
        // envia e-mail com link assinado (válido 1h)
    }
}
```

---

## 6. Controle de acesso por perfil (RBAC simples)

| Funcionalidade | admin | gestor | viewer |
|---|:---:|:---:|:---:|
| Ver dashboard | ✅ | ✅ | ✅ |
| Buscar animais | ✅ | ✅ | ✅ |
| Editar animal | ✅ | ✅ | ❌ |
| Lançar reprodução | ✅ | ✅ | ❌ |
| Criar temporada | ✅ | ✅ | ❌ |
| Gerenciar usuários | ✅ | ❌ | ❌ |
| Ver audit log | ✅ | ❌ | ❌ |
| Exportar dados | ✅ | ✅ | ❌ |

```php
// src/Middleware/AuthMiddleware.php
class AuthMiddleware
{
    public static function exigir(string ...$perfis): void
    {
        $usuario = Auth::usuario();
        if (!$usuario) {
            header('Location: /login'); exit;
        }
        if ($perfis && !in_array($usuario['perfil'], $perfis, true)) {
            http_response_code(403);
            include __DIR__ . '/../Views/errors/403.php';
            exit;
        }
    }
}

// Uso em qualquer controller:
AuthMiddleware::exigir('admin', 'gestor');
```

---

## 7. Configuração na Hostinger

### 7.1 Requisitos do plano

- **Plano:** Business ou superior (PHP 8.2, MySQL 8, SSL gratuito)
- **PHP version:** 8.2 (configurar no hPanel)
- **Extensions:** pdo_mysql, mbstring, json, openssl, intl, apcu

### 7.2 php.ini customizado (via hPanel)

```ini
; .user.ini na raiz do projeto (Hostinger respeita este arquivo)
display_errors = Off
log_errors = On
error_log = /home/usuario/logs/php_errors.log
expose_php = Off
session.cookie_httponly = 1
session.cookie_secure = 1
session.cookie_samesite = "Strict"
session.use_strict_mode = 1
upload_max_filesize = 10M
max_execution_time = 30
memory_limit = 128M
```

### 7.3 Estrutura de deploy

```
/home/u123456/
├── public_html/           ← document_root (apenas a pasta public/)
│   ├── index.php
│   ├── .htaccess
│   └── assets/
├── maragogipe_app/        ← fora do document_root (src/, vendor/, .env)
│   ├── src/
│   ├── vendor/
│   ├── .env
│   └── composer.json
└── logs/
    └── php_errors.log
```

> **Importante:** o `vendor/`, `.env` e todo o código-fonte ficam **fora** do `public_html`. Apenas os arquivos públicos ficam expostos.

---

## 8. Migração SQLite → MySQL

### 8.1 Script de migração (scripts/migrate_sqlite_to_mysql.php)

```php
<?php
// Executa localmente: php migrate_sqlite_to_mysql.php
$sqlite = new PDO('sqlite:maragogipe.db');
$mysql  = new PDO('mysql:host=localhost;dbname=maragogipe;charset=utf8mb4', 'user', 'pass');
$mysql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$mysql->beginTransaction();
try {
    // 1. Migrar dim_animal
    $animais = $sqlite->query("SELECT * FROM Dim_Animal")->fetchAll(PDO::FETCH_ASSOC);
    $stm = $mysql->prepare("INSERT INTO dim_animal
        (animal_id, nome, numero, registro, especie, sexo, pelagem,
         nascimento, ano_nascimento, idade_anos, situacao, local_atual,
         pai, mae, avo_paterno, avo_materno, apto_estacao)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    foreach ($animais as $a) {
        $stm->execute([
            $a['AnimalID'], $a['Nome'], $a['Numero'], $a['Registro'],
            $a['Especie'], $a['Sexo'], $a['Pelagem'],
            $a['Nascimento'] ?: null, $a['AnoNascimento'] ?: null,
            $a['IdadeAnos'] ?: null, $a['Situacao'], $a['LocalAtual'],
            $a['Pai'], $a['Mae'], $a['AvoPaterno'], $a['AvoMaterno'],
            $a['AptoEstacao'] === 'S' ? 1 : 0,
        ]);
    }

    // 2. Migrar dim_temporada
    // 3. Migrar fato_reproducao
    // 4. Migrar fato_ocorrencias
    // 5. Migrar fato_vendas
    // ... (mesma lógica)

    $mysql->commit();
    echo "Migração concluída.\n";
} catch (Throwable $e) {
    $mysql->rollBack();
    echo "Erro: " . $e->getMessage() . "\n";
}
```

---

## 9. Funcionalidades novas sugeridas

### 9.1 Recuperação de senha por e-mail
- Link com token SHA-256 assinado, validade 1 hora
- Envio via PHPMailer + SMTP Hostinger

### 9.2 2FA (Autenticação de dois fatores)
- TOTP compatível com Google Authenticator / Authy
- Biblioteca: `spomky-labs/otphp`
- Opcional por usuário, obrigatório para `admin`

### 9.3 Exportação de dados
- Export CSV / Excel da tabela de estação
- Biblioteca: `PhpSpreadsheet`

### 9.4 Upload de foto do animal
- Armazenamento em `/home/usuario/uploads/animais/`
- Validação: apenas JPG/PNG, max 5 MB
- Thumbnail automático com GD

### 9.5 Log de auditoria visível
- Página admin mostrando quem editou o quê e quando

### 9.6 Cálculo automático de idade
- Trigger MySQL ou cron PHP para recalcular `idade_anos` diariamente

---

## 10. Dependências (composer.json)

```json
{
    "require": {
        "php": "^8.2",
        "vlucas/phpdotenv": "^5.6",
        "phpmailer/phpmailer": "^6.9",
        "spomky-labs/otphp": "^11.0",
        "phpoffice/phpspreadsheet": "^2.0"
    },
    "require-dev": {
        "phpunit/phpunit": "^11.0",
        "squizlabs/php_codesniffer": "^3.9"
    },
    "autoload": {
        "psr-4": {
            "App\\": "src/"
        }
    }
}
```

---

## 11. Testes

### 11.1 Estrutura de testes

```
tests/
├── Unit/
│   ├── Models/AnimalTest.php
│   ├── Core/CsrfTest.php
│   └── Core/AuthTest.php
├── Integration/
│   ├── ReproducaoTest.php
│   └── TemporadaTest.php
└── phpunit.xml
```

### 11.2 Exemplo de teste unitário

```php
// tests/Unit/Core/CsrfTest.php
class CsrfTest extends \PHPUnit\Framework\TestCase
{
    public function test_token_gerado_e_validado(): void
    {
        session_start();
        $token = Csrf::token();
        $this->assertTrue(Csrf::validar($token));
        $this->assertFalse(Csrf::validar('token_errado'));
    }
}
```

---

## 12. Checklist de segurança (pré-deploy)

- [ ] `.env` fora do `public_html`
- [ ] `display_errors = Off` em produção
- [ ] SSL/HTTPS ativo e forçado
- [ ] Todos os `INSERT`/`UPDATE` usam prepared statements com `?`
- [ ] Todos os formulários têm token CSRF
- [ ] Cookies de sessão com `Secure`, `HttpOnly`, `SameSite=Strict`
- [ ] Rate limiting no login (máx. 5 tentativas / 10 min)
- [ ] `Options -Indexes` no `.htaccess`
- [ ] Upload valida tipo MIME (não só extensão)
- [ ] Senha exige mínimo 10 caracteres + complexidade
- [ ] Senhas armazenadas com `password_hash(PASSWORD_BCRYPT, ['cost' => 12])`
- [ ] Logs de erro gravados em arquivo, não exibidos na tela
- [ ] Usuário do banco MySQL com permissões mínimas (sem `DROP`, `CREATE`)
- [ ] Backup automático configurado na Hostinger

---

## 13. Estimativa de esforço

| Fase | Atividade | Estimativa |
|---|---|---|
| 1 | Criar schema MySQL + migrar dados | 1–2 dias |
| 2 | Core (DB, Router, Session, Auth, CSRF) | 2–3 dias |
| 3 | Login, recuperação de senha, 2FA | 2 dias |
| 4 | Migrar controllers/views do dashboard | 3–4 dias |
| 5 | Gestão de animais + reprodução | 3–4 dias |
| 6 | RBAC + audit log | 1 dia |
| 7 | Testes + hardening | 2 dias |
| 8 | Deploy e configuração Hostinger | 1 dia |
| **Total** | | **~15–19 dias úteis** |

---

*Documento gerado em 2026-06-27 · Agropecuária Maragogipe · Itaquiraí / MS*
