-- Corrige 3 registros com GestacaoDias biologicamente impossíveis
-- identificados em análise de consistência (2026-06-25)

-- LUANA 2016/2017: DataCobertura=2011-12-22 é cópia acidental da temporada
-- 2011/2012. Data correta desconhecida; zeramos cobertura e dias calculados.
UPDATE Fato_Reproducao
SET DataCobertura = NULL,
    GestacaoDias  = NULL
WHERE MatrizID    = 'AN-5FA8C5C8'
  AND Temporada   = '2016/2017'
  AND DataCobertura = '2011-12-22';

-- RITINHA TUFF MRG 2017/2018: DataCobertura=2016-09-11 pertence à temporada
-- 2016/2017. Data correta desconhecida; zeramos cobertura e dias calculados.
UPDATE Fato_Reproducao
SET DataCobertura = NULL,
    GestacaoDias  = NULL
WHERE MatrizID    = 'AN-8AF82111'
  AND Temporada   = '2017/2018'
  AND DataCobertura = '2016-09-11';

-- MONARCA REY MRG 2025/2026: DataParto registra a data do aborto (180 dias).
-- NotaRodape='Abortou' e GrauSangueCria='ABORTOU' confirmam. Corrige Resultado.
UPDATE Fato_Reproducao
SET Resultado = 'Aborto'
WHERE MatrizID  = 'AN-F16953F1'
  AND Temporada = '2025/2026'
  AND Resultado = 'Prenhe'
  AND NotaRodape LIKE '%Abortou%';
