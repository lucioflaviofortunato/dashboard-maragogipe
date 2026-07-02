# Modelagem de Dados — Agropecuária Maragogipe

Banco de dados: **SQLite** (`maragogipe.db`)  
Arquitetura: **Star Schema** (dimensões + fatos + view de resumo)

---

## Tabelas

### `Dim_Animal` — Dimensão Principal

Cadastro de todos os animais da fazenda.

| Coluna | Tipo | Descrição |
|---|---|---|
| `AnimalID` | TEXT PK | Identificador único (`AN-XXXXXXXX`, hex aleatório) |
| `Nome` | TEXT | Nome do animal (sempre maiúsculo) |
| `Especie` | TEXT | `Equino` / `Asinino` / `Muar` |
| `Sexo` | TEXT | `M` / `F` |
| `Nascimento` | TEXT | Data de nascimento (`YYYY-MM-DD`) |
| `AnoNascimento` | INT | Ano extraído de `Nascimento` (derivado) |
| `IdadeAnos` | REAL | Idade calculada em anos (derivado) |
| `FaixaEtaria` | TEXT | `0-1 (Potro)` / `1-3 (Jovem)` / `3-8 (Adulto)` / `8-15 (Maduro)` / `15+ (Idoso)` |
| `Registro` | TEXT | Número de registro oficial |
| `Numero` | TEXT | Número de campo interno |
| `Situacao` | TEXT | `Ativo/Plantel` / `Inativo` / `Vendido` / `Morto` |
| `LocalAtual` | TEXT | Localidade/retiro atual |
| `Pelagem` | TEXT | Descrição da pelagem |
| `Classificacao` | TEXT | Classificação zootécnica |
| `Caracteristicas` | TEXT | Características de destaque |
| `SugestaoVenda` | TEXT | Flag ou nota de sugestão de venda |
| `AptoEstacao` | TEXT | `S` se apto para estação reprodutiva atual |
| `Procedencia` | TEXT | Origem/procedência do animal |
| **Genealogia** | | |
| `Pai` | TEXT | Nome do pai (referência textual a `Nome`) |
| `Mae` | TEXT | Nome da mãe (referência textual a `Nome`) |
| `MaeNumero` | TEXT | Número de campo da mãe |
| `AvoPaterno` | TEXT | Nome do avô paterno |
| `AvoMaterno` | TEXT | Nome do avô materno |
| `ProcedenciaMaterna` | TEXT | Origem materna quando a mãe não tem registro |
| **Doma** | | |
| `Domador` | TEXT | Nome do domador |
| `DataDoma` | TEXT | Data da doma (`YYYY-MM-DD`) |
| `LocalDoma` | TEXT | Local onde foi domado |
| `ClassifDoma` | TEXT | Classificação da doma |
| **Venda / Morte** | | |
| `Vendido` | TEXT | `Sim` se vendido |
| `DataVenda` | TEXT | Data da venda |
| `LocalVenda` | TEXT | Destino/comprador |
| `DataMorte` | TEXT | Data do óbito |
| `CausaMorte` | TEXT | Causa do óbito |
| `Status` | TEXT | Campo auxiliar de status |

**Regra de espécie derivada automaticamente:**  
Quando pai e mãe estão cadastrados, a espécie da cria é inferida:  
`Equino × Equino → Equino` · `Asinino × Asinino → Asinino` · `cruzamento misto → Muar`

---

### `Fato_Reproducao` — Fato de Reprodução

Um registro por cobertura/estação de cada matriz.

| Coluna | Tipo | Descrição |
|---|---|---|
| `MatrizID` | TEXT FK → `Dim_Animal.AnimalID` | Animal fêmea coberto |
| `Temporada` | TEXT | Estação reprodutiva (`AAAA/AAAA`, ex: `2024/2025`) |
| `Especie` | TEXT | Espécie da matriz nesta temporada |
| `Reprodutor` | TEXT | Nome do reprodutor utilizado |
| `DataCobertura` | TEXT | Data da cobertura (`YYYY-MM-DD`) |
| `DiagnosticoGestacao` | TEXT | `P` (prenhe) / `V` (vazia) / outros |
| `Resultado` | TEXT | Resultado final (`Prenhe`, `Aborto`, etc.) |
| `PrevParto` | TEXT | Previsão de parto (`YYYY-MM-DD`) |
| `DataParto` | TEXT | Data efetiva do parto |
| `SexoCria` | TEXT | Sexo da cria nascida (`M` / `F`) |
| `PelagemCria` | TEXT | Pelagem da cria |
| `GrauSangue` | TEXT | Grau de sangue da matriz |
| `GrauSangueCria` | TEXT | Grau de sangue da cria |
| `GestacaoDias` | INT | Duração da gestação em dias (calculado) |
| `NotaRodape` | TEXT | Observações / nota de rodapé |

**Nota:** `Reprodutor` é referência textual ao `Nome` em `Dim_Animal`; não há FK explícita.

---

### `Fato_Ocorrencias` — Fato de Ocorrências

Eventos do ciclo de vida de cada animal.

| Coluna | Tipo | Descrição |
|---|---|---|
| `AnimalID` | TEXT FK → `Dim_Animal.AnimalID` | Animal envolvido |
| `Temporada` | TEXT | Estação associada |
| `TipoOcorrencia` | TEXT | `Aborto` / `Natimorto` / `Morte` / `Morte Produto` / `Morte Matriz` / `Venda` / `Doma` / outros |
| `DataOcorrencia` | TEXT | Data do evento (`YYYY-MM-DD`) |
| `Descricao` | TEXT | Detalhes do evento |
| `Origem` | TEXT | Fonte/origem do registro |

---

### `Fato_Vendas` — Fato de Vendas

Registros financeiros de animais vendidos.

| Coluna | Tipo | Descrição |
|---|---|---|
| `AnimalID` | TEXT FK → `Dim_Animal.AnimalID` | Animal vendido |
| `Valor` | REAL | Valor da venda (R$) |
| *(demais colunas)* | | Não mapeadas explicitamente no código |

---

### `Resumo_Temporada` — View / Tabela de Resumo

Indicadores agregados por temporada e espécie (provável view materializada).

| Coluna | Tipo | Descrição |
|---|---|---|
| `Temporada` | TEXT | Estação reprodutiva |
| `Especie` | TEXT | Espécie filtrada |
| `Matrizes` | INT | Total de matrizes na estação |
| `Partos` | INT | Total de partos |
| `[TaxaPrenhez_%]` | REAL | Taxa de prenhez (%) |

---

## Diagrama de Relacionamentos

```
Dim_Animal
│   AnimalID (PK)
│   Nome
│   Pai ──────────────────────────────────┐  (referência textual)
│   Mae ──────────────────────────────────┤  (referência textual)
│   AvoPaterno, AvoMaterno ───────────────┘  (referência textual)
│
├──< Fato_Reproducao
│        MatrizID → AnimalID
│        Reprodutor → Nome  (sem FK formal)
│
├──< Fato_Ocorrencias
│        AnimalID → AnimalID
│
└──< Fato_Vendas
         AnimalID → AnimalID

Resumo_Temporada  (view agregada de Fato_Reproducao)
```

---

## Domínios e Enumerações

| Campo | Valores possíveis |
|---|---|
| `Especie` | `Equino`, `Asinino`, `Muar` |
| `Sexo` | `M`, `F` |
| `Situacao` | `Ativo/Plantel`, `Inativo`, `Vendido`, `Morto` |
| `DiagnosticoGestacao` | `P` (prenhe), `V` (vazia) |
| `FaixaEtaria` | `0-1 (Potro)`, `1-3 (Jovem)`, `3-8 (Adulto)`, `8-15 (Maduro)`, `15+ (Idoso)` |
| `TipoOcorrencia` | `Aborto`, `Natimorto`, `Morte`, `Morte Produto`, `Morte Matriz`, `Venda`, `Doma` |
| `AptoEstacao` | `S` (apto) ou vazio |
| `Vendido` | `Sim` ou vazio |

---

## Observações de Integridade

- **Genealogia por nome:** as colunas `Pai`, `Mae`, `AvoPaterno` e `AvoMaterno` em `Dim_Animal` são referências textuais ao campo `Nome`, sem chave estrangeira formal. A resolução para `AnimalID` é feita em tempo de leitura no código (`animalIdPorNome()`).
- **Reprodutor sem FK:** o campo `Reprodutor` em `Fato_Reproducao` também é textual; machos são localizados por nome para exibição de estatísticas.
- **Espécie derivada:** a espécie de novos animais é inferida automaticamente pela combinação das espécies de pai e mãe; migrations corrigem classificações históricas em cascata.
- **Datas:** todas as datas são armazenadas como TEXT no formato ISO `YYYY-MM-DD`.
- **GestacaoDias:** calculado como `DataParto - DataCobertura`; valores fora do intervalo 250–400 dias são excluídos das médias por serem biologicamente inconsistentes.
