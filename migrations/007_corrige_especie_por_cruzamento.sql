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
