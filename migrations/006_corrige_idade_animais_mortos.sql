-- Corrige IdadeAnos e FaixaEtaria de animais mortos:
-- a idade deve ser calculada do nascimento até a data da morte, não até hoje.

UPDATE Dim_Animal
SET
  IdadeAnos = ROUND(
    (julianday(DataMorte) - julianday(Nascimento)) / 365.25,
    1
  ),
  FaixaEtaria = CASE
    WHEN (julianday(DataMorte) - julianday(Nascimento)) / 365.25 < 1   THEN '0-1 (Potro)'
    WHEN (julianday(DataMorte) - julianday(Nascimento)) / 365.25 < 3   THEN '1-3 (Jovem)'
    WHEN (julianday(DataMorte) - julianday(Nascimento)) / 365.25 < 8   THEN '3-8 (Adulto)'
    WHEN (julianday(DataMorte) - julianday(Nascimento)) / 365.25 < 15  THEN '8-15 (Maduro)'
    ELSE '15+ (Idoso)'
  END
WHERE
  Situacao = 'Morto'
  AND DataMorte IS NOT NULL AND DataMorte <> ''
  AND Nascimento IS NOT NULL AND Nascimento <> '';
