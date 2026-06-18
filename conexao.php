<?php
// ==========================================
// CONFIGURAÇÃO DA CONEXÃO COM O BANCO DE DADOS (PDO)
// ==========================================
/*
   Definição dos parâmetros de conexão locais para o ambiente de desenvolvimento (XAMPP).
   Em um cenário de produção (servidor web real), esses dados de credenciais seriam 
   armazenados em um arquivo isolado de variáveis de ambiente (.env) por motivos de segurança.
*/
$host = 'localhost';       // Endereço do servidor de banco de dados (neste caso, a própria máquina)
$dbname = 'biblioteca_db'; // Nome da base de dados relacional criada no phpMyAdmin
$usuario = 'root';         // Usuário administrador padrão criado automaticamente pelo XAMPP
$senha = '';               // A senha padrão do MySQL no ambiente de testes do XAMPP é vazia/nula

try {
    /* Criação da instância do PDO (PHP Data Objects).
       O PDO é uma camada de abstração de dados de alto nível, segura e orientada a objetos.
       A grande vantagem do PDO sobre o antigo 'mysqli' é que ele suporta múltiplos bancos de dados
       (se você decidir mudar o projeto de MySQL para PostgreSQL ou SQL Server, basta alterar a string de conexão).
       
       Definimos o charset como 'utf8mb4' para garantir que o PHP envie e receba dados preservando
       acentuações da língua portuguesa, cedilhas e caracteres especiais sem corromper as strings.
    */
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $usuario, $senha);
    
    /* Configuração do Modo de Erros (Error Mode):
       Configuramos o PDO para lançar exceções (ERRMODE_EXCEPTION) sempre que um comando SQL falhar.
       Em termos de arquitetura, isso é crucial: permite que qualquer erro de banco disparado aqui seja
       capturado e tratado individualmente nos blocos try/catch que programamos no 'index.php' 
       (como na validação de chaves duplicadas ou restrições de histórico).
    */
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
} catch (PDOException $e) {
    /* Tratamento de Exceções de Conexão:
       Se o MySQL estiver desligado no painel do XAMPP ou os parâmetros acima estiverem incorretos,
       o bloco catch intercepta a falha imediatamente, impedindo que o PHP exiba informações estruturais
       sensíveis da aplicação na tela. A função die() encerra a execução do sistema exibindo apenas a mensagem técnica.
    */
    die("Erro fatal de conexão com o banco de dados: " . $e->getMessage());
}
?>