# Painel de Equídeos — Agropecuária Maragogipe

Dashboard web em PHP + SQLite com os indicadores de reprodução e manejo.

## Arquivos
- `index.php` — página principal (cards de indicadores, gráficos, busca de animais)
- `animal.php` — ficha individual (genealogia, doma, histórico reprodutivo, filhos, linha do tempo)
- `db.php` — funções de consulta ao banco
- `style.css` — visual (identidade Maragogipe: azul-marinho + verde-limão)
- `maragogipe.db` — banco SQLite com todos os dados

## Como rodar (passo a passo)

1. Instale o PHP (se ainda não tiver). No Windows, abra o PowerShell e rode:
   ```
   winget install PHP.PHP.8.4
   ```

2. Coloque todos os arquivos numa pasta (ex.: `C:\maragogipe`).

3. Abra o PowerShell nessa pasta e rode:
   ```
   php -S localhost:8000
   ```

4. Abra o navegador em: **http://localhost:8000**

Pronto. O dashboard roda direto, sem precisar de Apache, MySQL ou internet.

## Como usar
- **Página principal**: mostra os indicadores gerais, distribuição por retiro e situação, e a taxa de prenhez por temporada.
- **Busca**: digite nome, registro ou número do animal e clique em Buscar.
- **Ficha**: clique em qualquer animal nos resultados para ver o histórico completo — genealogia, doma, reprodução por temporada, filhos e a linha do tempo de ocorrências (vendas, mortes, abortos, etc.).

## Atualizar os dados
Quando a planilha mudar, é só regenerar o arquivo `maragogipe.db` (mesmo processo de extração) e substituir o arquivo na pasta. As páginas continuam as mesmas.
