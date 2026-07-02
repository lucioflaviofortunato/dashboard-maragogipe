-- Migração 008: Categoria do animal + controle de sequência de numeração interna
--
-- Regras informadas pelo usuário:
--   Equino: uma única sequência geral (último usado: 1018)
--   Muar:   uma única sequência geral (último usado: 282)
--   Asinino: sequências separadas por categoria
--     Recria Fêmea  (nascida na fazenda): último usado 293
--     Recria Macho  (nascido na fazenda): último usado 221
--     Compra Fêmea  (comprada de terceiros): último usado 547
--     Compra Macho  (comprado de terceiros): não recebe numeração

ALTER TABLE Dim_Animal ADD COLUMN Categoria TEXT;

CREATE TABLE IF NOT EXISTS Dim_SequenciaNumeracao (
    Chave TEXT PRIMARY KEY,
    Descricao TEXT NOT NULL,
    UltimoNumero INTEGER NOT NULL,
    UltimoAnimal TEXT
);

INSERT OR IGNORE INTO Dim_SequenciaNumeracao (Chave, Descricao, UltimoNumero, UltimoAnimal) VALUES
    ('Equino',                  'Equino (sequência geral)',        1018, NULL),
    ('Muar',                    'Muar (sequência geral)',           282, NULL),
    ('Asinino:Recria Fêmea',    'Asinino - Recria Fêmea',           293, NULL),
    ('Asinino:Recria Macho',    'Asinino - Recria Macho',           221, NULL),
    ('Asinino:Compra Fêmea',    'Asinino - Compra (Fêmea)',         547, 'GOIÂNIA');
