-- Migração 007: Corrige Especie por regras de cruzamento
-- Regras:
--   Pai Asinino + Mãe Equina  → Muar  (e vice-versa)
--   Pai Equino  + Mãe Asinina → Muar
--   Pai Asinino + Mãe Asinina → Asinino

-- Caso 1: Pai Asinino + Mãe Equina marcados como Equino → Muar (152 animais)
UPDATE Dim_Animal
SET Especie = 'Muar'
WHERE Especie = 'Equino'
  AND EXISTS (
    SELECT 1 FROM Dim_Animal p WHERE p.Nome = Dim_Animal.Pai AND p.Especie = 'Asinino'
  )
  AND EXISTS (
    SELECT 1 FROM Dim_Animal m WHERE m.Nome = Dim_Animal.Mae AND m.Especie = 'Equino'
  );

-- Caso 2: Pai Equino + Mãe Asinina marcados como Equino → Muar (17 animais)
UPDATE Dim_Animal
SET Especie = 'Muar'
WHERE Especie = 'Equino'
  AND EXISTS (
    SELECT 1 FROM Dim_Animal p WHERE p.Nome = Dim_Animal.Pai AND p.Especie = 'Equino'
  )
  AND EXISTS (
    SELECT 1 FROM Dim_Animal m WHERE m.Nome = Dim_Animal.Mae AND m.Especie = 'Asinino'
  );

-- Caso 3: Pai Asinino + Mãe Asinina marcados como Equino → Asinino (52 animais, inclui RIQUEZA AN-5BDEE193)
UPDATE Dim_Animal
SET Especie = 'Asinino'
WHERE Especie = 'Equino'
  AND EXISTS (
    SELECT 1 FROM Dim_Animal p WHERE p.Nome = Dim_Animal.Pai AND p.Especie = 'Asinino'
  )
  AND EXISTS (
    SELECT 1 FROM Dim_Animal m WHERE m.Nome = Dim_Animal.Mae AND m.Especie = 'Asinino'
  );

-- Caso 4: Equino + Equino marcados como Muar → Equino
-- Campo Mae/Pai pode conter sufixo " - proprietário"; necessário strip antes do match.
-- Correção manual: CONSTRUTOR DA MARAGOGIPE (AN-283C85CC)
--   Pai=TOPÁZIO (Equino) + Mãe=MANDALA (Equino, campo "MANDALA - Cézar M. da Silva") → Equino
UPDATE Dim_Animal
SET Especie = 'Equino'
WHERE AnimalID = 'AN-283C85CC';

-- Aplicação completa das 4 regras via PHP (run_migr007_full.php) — 179 animais corrigidos:
--   Muar→Equino: 95  (pai Equino + mãe Equino)
--   Muar→Asinino: 6  (pai Asinino + mãe Asinino)
--   Asinino→Muar: 64 (pai Asinino + mãe Equino, ou vice-versa)
--   Equino→Muar: 12  (pai Asinino + mãe Equino, ou vice-versa)
--   Asinino→Equino/Equino→Asinino: 2 (Equino+Equino ou Asinino+Asinino corrigidos)
-- Lógica: strip de sufixo " - proprietário" no campo Pai/Mae antes do lookup.
-- fix: CURICACA DA MG (AN-0AC6A36B) Equino->Muar: pai TOPAZIO (sem acento=TOPÁZIO/Asinino) + mae INGRATA (Equino)
UPDATE Dim_Animal SET Especie='Muar' WHERE AnimalID='AN-0AC6A36B';

-- Varredura final com normalização de acentos + strip de parênteses — 478 animais corrigidos:
--   Muar->Equino: 321 | Equino->Muar: 88 | Muar->Asinino: 45
--   Asinino->Muar: 20 | Asinino->Equino: 2 | Equino->Asinino: 2
-- Totais: 1438 Equino, 703 Asinino, 203 Muar

-- Correção por pelagem híbrida (pelo de rato, ruã, ruã fogo = nunca equino puro):
-- 1. Machos confirmados Asinino pela pelagem dos filhos com mães Equino:
--    DOURADO, TUFÃO, DIAMANTE, PLAYBOY, DIAMANTE 28
-- 2. 187 Equinos com pelagem híbrida → Muar
-- 3. Repropagação: +225 correções em cascata
-- Totais: 1166 Equino · 707 Asinino · 471 Muar
