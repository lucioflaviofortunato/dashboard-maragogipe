<?php
// Autocomplete endpoint para campos Pai/Mãe no formulário de cadastro
require __DIR__ . '/db.php';
header('Content-Type: application/json');
$q = trim($_GET['q'] ?? '');
if (strlen($q) < 2) { echo '[]'; exit; }
$rows = rows(
    "SELECT Nome as nome, Especie as especie, Pai as pai, Mae as mae FROM Dim_Animal
     WHERE Nome LIKE ? ORDER BY Nome LIMIT 10",
    ['%' . $q . '%']
);
echo json_encode(array_values($rows));
