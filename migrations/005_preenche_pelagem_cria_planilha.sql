-- Preenche PelagemCria em Fato_Reproducao a partir da planilha Equideos Ativos.xlsx
-- Corrige ETL: coluna PelagemCria n?o foi importada para temporadas 2023/2024 e 2024/2025
-- Fonte: abas JUMENTAS 2023-2024, JUMENTAS 2024-2025, ?GUAS CRIA 2023-2024, ?GUAS CRIA 2024-2025

UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-037766FA' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-086147A4' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-0AA3DE9B' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-0CEFF57B' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'PELO DE RATO' WHERE MatrizID = 'AN-187DFBBE' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-2194A92B' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-23FA31FF' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = '*' WHERE MatrizID = 'AN-25D3BBE3' AND Temporada = '2025/2026';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-2D2C6943' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'ALAZÃO' WHERE MatrizID = 'AN-32C90D4C' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-400D6972' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-5FC596D0' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-7A7FF8C3' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'PELO DE RATO' WHERE MatrizID = 'AN-7B511FA4' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-7EDAB2E6' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-99F14AAD' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-9E8D9388' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'ROSILHO' WHERE MatrizID = 'AN-A62B3947' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-AAED5494' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-C8B802D8' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-CCBA6728' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-DE5738E6' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-E0DA2745' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-E811DF80' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-ECA98822' AND Temporada = '2023/2024';
UPDATE Fato_Reproducao SET PelagemCria = 'RUÃ' WHERE MatrizID = 'AN-FBB5ED67' AND Temporada = '2023/2024';

-- Propaga PelagemCria para Dim_Animal dos filhotes que n?o t?m Pelagem
-- Usa JOIN com mae via Nome para evitar ambiguidade de coluna
UPDATE Dim_Animal
SET Pelagem = (
    SELECT fr.PelagemCria
    FROM Fato_Reproducao fr
    JOIN Dim_Animal mae ON mae.AnimalID = fr.MatrizID
    WHERE UPPER(TRIM(mae.Nome)) = UPPER(TRIM(Dim_Animal.Mae))
      AND fr.DataParto IS NOT NULL AND fr.DataParto <> ''
      AND fr.PelagemCria IS NOT NULL AND fr.PelagemCria <> ''
      AND CAST(SUBSTR(fr.DataParto,1,4) AS INT)
          BETWEEN (CAST(Dim_Animal.AnoNascimento AS INT) - 1)
              AND (CAST(Dim_Animal.AnoNascimento AS INT) + 1)
    LIMIT 1
)
WHERE Pelagem IS NULL
  AND Mae IS NOT NULL AND Mae <> ''
  AND AnoNascimento IS NOT NULL
  AND EXISTS (
    SELECT 1 FROM Fato_Reproducao fr
    JOIN Dim_Animal mae ON mae.AnimalID = fr.MatrizID
    WHERE UPPER(TRIM(mae.Nome)) = UPPER(TRIM(Dim_Animal.Mae))
      AND fr.PelagemCria IS NOT NULL AND fr.PelagemCria <> ''
      AND CAST(SUBSTR(fr.DataParto,1,4) AS INT)
          BETWEEN (CAST(Dim_Animal.AnoNascimento AS INT) - 1)
              AND (CAST(Dim_Animal.AnoNascimento AS INT) + 1)
  );
