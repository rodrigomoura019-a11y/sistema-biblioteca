<?php
require_once 'conexao.php'; // Estabelece a conexão com o banco de dados via PDO

// ==========================================
// 1. MOTOR DE OPERAÇÕES (Empréstimo, Devolução e Perda)
// ==========================================
// Verifica se o formulário disparou um POST e se os campos essenciais chegaram
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao'])) {

    $acao = $_POST['acao']; // Pode ser 'emprestar', 'devolver', 'quitar_divida', etc.
    $codigo_barras = isset($_POST['codigo_barras']) ? trim($_POST['codigo_barras']) : '';
    // Extrai apenas os números do CPF usando Expressão Regular (Regex). Se não existir (na devolução), fica vazio.
    $cpf = isset($_POST['cpf_leitor']) ? preg_replace('/\D/', '', $_POST['cpf_leitor']) : '';

    try {
        if ($acao === 'emprestar') {
            // --- VALIDAÇÃO DE NEGÓCIO ---
            // 1. O livro existe e pode ser emprestado?
            $stmt = $pdo->prepare("SELECT status FROM acervo WHERE codigo_barras = ?");
            $stmt->execute([$codigo_barras]);
            $livro = $stmt->fetch();

            if (!$livro) throw new Exception("Código de barras não encontrado no acervo.");
            if ($livro['status'] !== 'Disponível') throw new Exception("Exemplar indisponível (Status: {$livro['status']}).");

            // 2. O leitor existe e não está bloqueado?
            $stmt = $pdo->prepare("SELECT status FROM leitores WHERE cpf = ?");
            $stmt->execute([$cpf]);
            $leitor = $stmt->fetch();

            if (!$leitor) throw new Exception("CPF não cadastrado no sistema.");
            if ($leitor['status'] !== 'Ativo') throw new Exception("Operação bloqueada: Leitor Suspenso ou Inativo.");

            // 3. Consulta as regras do sistema (Quantos dias ele pode ficar com o livro?)
            $stmt = $pdo->query("SELECT dias_emprestimo FROM configuracoes WHERE id = 1");
            $dias = $stmt->fetchColumn();

            // --- INÍCIO DA TRANSAÇÃO SEGURA ---
            // O beginTransaction garante que ou tudo salva, ou nada salva. Evita dados corrompidos se a luz cair no meio do processo.
            $pdo->beginTransaction();

            // Grava o histórico do empréstimo somando os dias dinamicamente via SQL (DATE_ADD)
            $sqlEmprestimo = "INSERT INTO emprestimos (codigo_barras, cpf_leitor, data_emprestimo, data_vencimento) 
                              VALUES (?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? DAY))";
            $pdo->prepare($sqlEmprestimo)->execute([$codigo_barras, $cpf, $dias]);

            // Muda a etiqueta do livro na prateleira para "Emprestado"
            $pdo->prepare("UPDATE acervo SET status = 'Emprestado' WHERE codigo_barras = ?")->execute([$codigo_barras]);

            $pdo->commit(); // Tudo deu certo? Confirma as gravações no banco!

            // Redireciona limpando o cache da página (Padrão PRG) para evitar tela branca
            echo "<script>alert('Sucesso! Livro emprestado. O status no acervo foi atualizado.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#operacoes';</script>";
            exit;
        } elseif ($acao === 'devolver') {
            $pdo->beginTransaction();

            // 1. Busca os dados do empréstimo ativo para saber quem é o leitor e qual era o prazo
            $stmtBusca = $pdo->prepare("SELECT cpf_leitor, data_vencimento FROM emprestimos WHERE codigo_barras = ? AND status = 'Ativo'");
            $stmtBusca->execute([$codigo_barras]);
            $emprestimo = $stmtBusca->fetch();

            if (!$emprestimo) {
                $pdo->rollBack();
                throw new Exception("Não há empréstimo ativo para este exemplar.");
            }

            $cpf_leitor = $emprestimo['cpf_leitor'];
            $data_vencimento = $emprestimo['data_vencimento'];

            // 2. Carimba a devolução no histórico
            $pdo->prepare("UPDATE emprestimos SET status = 'Devolvido', data_devolucao = CURDATE() WHERE codigo_barras = ? AND status = 'Ativo'")->execute([$codigo_barras]);

            // 3. Devolve o livro para a prateleira
            $pdo->prepare("UPDATE acervo SET status = 'Disponível' WHERE codigo_barras = ?")->execute([$codigo_barras]);

            // 4. Calcula se houve atraso
            $dias_atraso = 0;
            $dataHoje = date('Y-m-d');
            if ($dataHoje > $data_vencimento) {
                $diff = date_diff(date_create($data_vencimento), date_create($dataHoje));
                $dias_atraso = $diff->days;
            }

            // ==================================================
            // MOTOR DE PROGRESSÃO DE SUSPENSÃO E ANISTIA
            // ==================================================
            if ($dias_atraso > 0) {
                $stmtLeitor = $pdo->prepare("SELECT qtd_infracoes, ultima_infracao FROM leitores WHERE cpf = ?");
                $stmtLeitor->execute([$cpf_leitor]);
                $dadosLeitor = $stmtLeitor->fetch();

                $infracoes = (int)$dadosLeitor['qtd_infracoes'];
                $dataUltimaInfracao = $dadosLeitor['ultima_infracao'];

                // Regra de Anistia (12 Meses sem infração zera o histórico)
                if ($dataUltimaInfracao) {
                    $dataAntiga = new DateTime($dataUltimaInfracao);
                    $dataHojeObj = new DateTime();
                    $mesesDiferenca = ($dataHojeObj->diff($dataAntiga)->y * 12) + $dataHojeObj->diff($dataAntiga)->m;

                    if ($mesesDiferenca >= 12) {
                        $infracoes = 0; // Leitor perdoado
                    }
                }

                $infracoes++;
                $dias_suspensao = 0;

                // Regra de Degraus
                if ($infracoes === 1) {
                    $dias_suspensao = $dias_atraso * 1;
                } elseif ($infracoes === 2) {
                    $dias_suspensao = $dias_atraso * 2;
                } else {
                    $dias_suspensao = 180; // Bloqueio de semestre para reincidentes contumazes
                }

                // Aplica a punição
                $dataFimSuspensao = date('Y-m-d', strtotime("+$dias_suspensao days"));
                $stmtUpdateLeitor = $pdo->prepare("UPDATE leitores SET status = 'Suspenso', fim_suspensao = ?, qtd_infracoes = ?, ultima_infracao = CURDATE() WHERE cpf = ?");
                $stmtUpdateLeitor->execute([$dataFimSuspensao, $infracoes, $cpf_leitor]);
            }

            // 6. Confirma todas as operações no banco (ACID)
            $pdo->commit();

            // Redireciona limpando o cache
            echo "<script>alert('Sucesso! Livro devolvido e status verificado.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#operacoes';</script>";
            exit;

            // ==========================================
            // AÇÃO: REPORTAR DANO (Livro volta, mas vai pro conserto)
            // ==========================================
        } elseif ($acao === 'reportar_dano') {
            $pdo->beginTransaction();

            // 1. Dá a baixa no empréstimo do leitor (carimba como Devolvido)
            $pdo->prepare("UPDATE emprestimos SET status = 'Devolvido', data_devolucao = CURDATE() WHERE codigo_barras = ? AND status = 'Ativo'")->execute([$codigo_barras]);

            // 2. Muda o status físico do exemplar para 'Em Reparo' (badge amarela)
            $pdo->prepare("UPDATE acervo SET status = 'Em Reparo' WHERE codigo_barras = ?")->execute([$codigo_barras]);

            $pdo->commit();
            echo "<script>alert('Dano reportado. Empréstimo encerrado e exemplar enviado para a fila de reparo.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#operacoes';</script>";
            exit;

            // ==========================================
            // AÇÃO: QUITAR DÍVIDA E REPOR PATRIMÔNIO
            // ==========================================
        } elseif ($acao === 'quitar_divida') {
            $pdo->beginTransaction();

            $codigo_antigo = $_POST['codigo_antigo'];
            $novo_codigo = trim($_POST['novo_codigo']);
            $nova_editora = trim($_POST['nova_editora']);
            $nova_edicao = trim($_POST['nova_edicao']);

            // Copia a matriz intelectual do livro antigo para o novo físico
            $stmtAntigo = $pdo->prepare("SELECT * FROM acervo WHERE codigo_barras = ?");
            $stmtAntigo->execute([$codigo_antigo]);
            $livroAntigo = $stmtAntigo->fetch();

            if (!$livroAntigo) throw new Exception("Erro: Livro matriz original não encontrado no acervo.");

            // Grava o novo código de barras com os mesmos metadados originais
            $sqlNovo = "INSERT INTO acervo (codigo_barras, cdu, titulo, autor, editora, edicao, genero, publico, temas, numero_chamada, status) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Disponível')";
            $pdo->prepare($sqlNovo)->execute([
                $novo_codigo,
                $livroAntigo['cdu'],
                $livroAntigo['titulo'],
                $livroAntigo['autor'],
                $nova_editora,
                $nova_edicao,
                $livroAntigo['genero'],
                $livroAntigo['publico'],
                $livroAntigo['temas'],
                $livroAntigo['numero_chamada']
            ]);

            // Finaliza o fluxo do objeto antigo e da transação com o leitor
            $pdo->prepare("UPDATE acervo SET status = 'Descartado' WHERE codigo_barras = ?")->execute([$codigo_antigo]);
            $pdo->prepare("UPDATE emprestimos SET status = 'Reposto', data_devolucao = CURDATE() WHERE codigo_barras = ? AND cpf_leitor = ? AND status = 'Extraviado'")->execute([$codigo_antigo, $cpf]);
            $pdo->prepare("UPDATE leitores SET status = 'Ativo', fim_suspensao = NULL, qtd_infracoes = 0 WHERE cpf = ?")->execute([$cpf]);

            $pdo->commit();
            echo "<script>alert('Reposição concluída com sucesso! Novo exemplar cadastrado e leitor desbloqueado com anistia total.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#leitores';</script>";
            exit;
        } else {
            echo "<script>alert('Ação de {$acao} está em desenvolvimento.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#operacoes';</script>";
            exit;
        }
    } catch (Exception $e) {
        // Se qualquer erro (Exception) for disparado lá em cima, desfaz tudo (rollBack) e avisa o usuário
        if ($pdo->inTransaction()) $pdo->rollBack();

        if ($e->getCode() == 23000 && $acao === 'quitar_divida') {
            echo "<script>alert('Atenção: O novo Código de Barras bipado já existe em nosso sistema. Verifique a etiqueta.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#leitores';</script>";
        } else {
            echo "<script>alert('Erro na operação: " . $e->getMessage() . "'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#operacoes';</script>";
        }
        exit;
    }
}

// ==========================================
// 2. MOTOR DE LEITORES (Cadastro ou Edição via Modal)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cpf']) && !isset($_POST['titulo']) && !isset($_POST['acao'])) {

    // Limpeza de dados de entrada (Segurança Básica)
    $cpf = preg_replace('/\D/', '', $_POST['cpf']);
    $nome = trim($_POST['nome']);
    $email = trim($_POST['email']);
    $telefone = preg_replace('/\D/', '', $_POST['telefone']);

    // Identifica se a requisição veio do botão de salvar comum ou do modal de edição
    $acaoForm = $_POST['acao_form'] ?? 'cadastrar';

    try {
        if ($acaoForm === 'editar_leitor') {
            // IMPORTANTE: Status e CPF não são alterados aqui para proteger a integridade do banco
            $sql = "UPDATE leitores SET nome = ?, email = ?, telefone = ? WHERE cpf = ?";
            $pdo->prepare($sql)->execute([$nome, $email, $telefone, $cpf]);
            $msg = "Dados do leitor atualizados com sucesso.";
        } else {
            $sql = "INSERT INTO leitores (cpf, nome, email, telefone) VALUES (?, ?, ?, ?)";
            $pdo->prepare($sql)->execute([$cpf, $nome, $email, $telefone]);
            $msg = "Cadastro realizado com sucesso.";
        }

        echo "<script>alert('$msg'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#leitores';</script>";
        exit;
    } catch (PDOException $e) {
        // 23000 = Violação de chave primária/única no MySQL (Tentou cadastrar CPF que já existe)
        if ($e->getCode() == 23000) {
            echo "<script>alert('Atenção: O CPF informado já consta em nossa base de dados.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#leitores';</script>";
        } else {
            echo "<script>alert('Erro na operação: " . $e->getMessage() . "'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#leitores';</script>";
        }
        exit;
    }
}

// ==========================================
// 3. MOTOR DE ACERVO (Cadastro ou Edição via Modal)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['titulo'], $_POST['codigo_barras']) && !isset($_POST['acao_excluir'])) {

    $titulo = trim($_POST['titulo']);
    $autor = trim($_POST['autor']);
    $editora = trim($_POST['editora']);
    $edicao = trim($_POST['edicao']);
    $cdu = trim($_POST['cdu']);
    $genero = trim($_POST['genero']);
    $publico = trim($_POST['publico']);
    $temas = trim($_POST['temas']);
    $codigo_barras = trim($_POST['codigo_barras']);
    $numero_chamada = trim($_POST['numero_chamada']);

    $acaoForm = $_POST['acao_form'] ?? 'cadastrar';

    try {
        if ($acaoForm === 'editar_acervo') {
            // O Status inicial e o código de barras são protegidos e não entram no UPDATE
            $sql = "UPDATE acervo SET cdu = ?, titulo = ?, autor = ?, editora = ?, edicao = ?, genero = ?, publico = ?, temas = ?, numero_chamada = ? WHERE codigo_barras = ?";
            $pdo->prepare($sql)->execute([$cdu, $titulo, $autor, $editora, $edicao, $genero, $publico, $temas, $numero_chamada, $codigo_barras]);
            $msg = "Dados do exemplar atualizados com sucesso.";
        } else {
            // Como é um livro novo, precisamos gravar o status inicial que o bibliotecário escolheu
            $status = trim($_POST['status']);
            $sql = "INSERT INTO acervo (codigo_barras, cdu, titulo, autor, editora, edicao, genero, publico, temas, numero_chamada, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql)->execute([$codigo_barras, $cdu, $titulo, $autor, $editora, $edicao, $genero, $publico, $temas, $numero_chamada, $status]);
            $msg = "Operação concluída: Exemplar registrado no acervo.";
        }

        echo "<script>alert('$msg'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#acervo';</script>";
        exit;
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            echo "<script>alert('Atenção: O Código de Barras informado já existe no acervo.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#cadastro';</script>";
        } else {
            echo "<script>alert('Erro técnico no banco: " . $e->getMessage() . "'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#acervo';</script>";
        }
        exit;
    }
}

// ==========================================
// 4. EXCLUSÃO DE ACERVO (Hard Delete)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_excluir']) && $_POST['acao_excluir'] === 'acervo') {
    try {
        $stmt = $pdo->prepare("DELETE FROM acervo WHERE codigo_barras = ?");
        $stmt->execute([trim($_POST['codigo_barras'])]);

        echo "<script>alert('Exemplar excluído permanentemente do sistema.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#acervo';</script>";
        exit;
    } catch (PDOException $e) {
        // Erro 23000 na deleção significa que a regra RESTRICT do banco impediu a ação 
        // porque existe um registro na tabela 'emprestimos' usando este código de barras.
        if ($e->getCode() == 23000) {
            echo "<script>alert('Operação bloqueada! Este exemplar possui um histórico de empréstimos. Use a opção de alterar o status para Descartado na edição.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#acervo';</script>";
        } else {
            echo "<script>alert('Erro ao excluir: " . $e->getMessage() . "'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#acervo';</script>";
        }
        exit;
    }
}

// ==========================================
// 5. MOTOR DE CONFIGURAÇÕES
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dias_emprestimo'])) {
    // Converte obrigatoriamente para inteiro (int) por segurança, evitando injeção de texto onde deve ir número
    $dias = (int) $_POST['dias_emprestimo'];
    $limite_livros = (int) $_POST['limite_livros'];
    $limite_renovacoes = (int) $_POST['limite_renovacoes'];
    $fator = (int) $_POST['fator_suspensao'];

    try {
        // Atualizamos direto o ID 1, pois a tabela de configurações é de linha única (Singleton Pattern)
        $sql = "UPDATE configuracoes SET dias_emprestimo = ?, limite_livros = ?, limite_renovacoes = ?, fator_suspensao = ? WHERE id = 1";
        $pdo->prepare($sql)->execute([$dias, $limite_livros, $limite_renovacoes, $fator]);

        echo "<script>alert('Parâmetros do sistema atualizados com sucesso.'); window.location.href = window.location.pathname + '?_t=' + Date.now() + '#configuracoes';</script>";
        exit;
    } catch (PDOException $e) {
        echo "<script>alert('Erro técnico ao atualizar: " . $e->getMessage() . "');</script>";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistema de Gestão de Biblioteca | Biblioteca Pública</title>
    <link rel="stylesheet" href="css/style.css">
</head>

<body>

    <header>
        <h1>Biblioteca Pública</h1>
        <nav>
            <ul>
                <li><a href="#operacoes">Operações</a></li>
                <li><a href="#acervo">Acervo</a></li>
                <li><a href="#cadastro">Cadastrar Exemplar</a></li>
                <li><a href="#leitores">Leitores</a></li>
                <li><a href="#configuracoes">Configurações</a></li>
            </ul>
        </nav>
    </header>

    <main>
        <section id="operacoes">
            <h2>Operações (Empréstimo / Devolução / Reportar Perda)</h2>
            <form id="formOperacoes" action="#" method="POST">
                <div class="form-group">
                    <label for="op_codigo_barras">Código de Barras do Exemplar:</label>
                    <input type="text" id="op_codigo_barras" name="codigo_barras" placeholder="Ex: 9876543210123" required>
                </div>

                <div class="form-group">
                    <label for="op_leitor_cpf">CPF do Leitor (Opcional na Devolução):</label>
                    <input type="text" id="op_leitor_cpf" name="cpf_leitor" pattern="\d{3}\.?\d{3}\.?\d{3}-?\d{2}" placeholder="Ex: 123.456.789-00">
                </div>

                <div class="form-actions" style="justify-content: space-between;">
                    <!-- Bloco 1: Ações de Rotina (Esquerda) -->
                    <div style="display: flex; gap: 15px;">
                        <button type="submit" name="acao" value="emprestar" class="btn-emprestar" onclick="document.getElementById('op_leitor_cpf').required = true;">Emprestar</button>
                        <button type="submit" name="acao" value="renovar" class="btn-renovar" onclick="document.getElementById('op_leitor_cpf').required = true;">Renovar</button>
                        <button type="submit" name="acao" value="devolver" class="btn-devolver" formnovalidate>Devolver</button>

                    </div>

                    <!-- Bloco 2: Tratamento de Problemas (Direita) -->
                    <div style="display: flex; gap: 15px;">
                        <button type="submit" name="acao" value="reportar_dano" class="btn-editar" formnovalidate>Reportar Dano</button>
                        <button type="submit" name="acao" value="reportar_perda" class="btn-excluir" formnovalidate onclick="return confirm('ATENÇÃO: Reportar perda bloqueará o leitor. Deseja prosseguir?');">Reportar Perda</button>
                    </div>
                </div>

                <div id="resultadoStatus" class="hidden"></div>
            </form>
        </section>

        <section id="acervo">
            <h2>Acervo</h2>
            <div class="ferramentas-busca">
                <span class="icone-busca">🔍</span>
                <input type="text" placeholder="Consultar exemplar por Código de Barras, Título ou Autor...">
            </div>

            <div class="tabela-container">
                <table id="tabelaAcervo">
                    <thead>
                        <tr>
                            <th>Cód. Barras</th>
                            <th>Sessão (CDU)</th>
                            <th>Título e Subtítulo</th>
                            <th>Autor</th>
                            <th>Editora</th>
                            <th>Edição</th>
                            <th>Gênero</th>
                            <th>Público-Alvo</th>
                            <th>Temas</th>
                            <th>Nº de Chamada</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        // Carrega todos os livros ordenados alfabeticamente pelo Título
                        $stmt = $pdo->query("SELECT * FROM acervo ORDER BY titulo ASC");

                        // FETCH_ASSOC converte a linha do banco em um array associativo (ex: $livro['titulo'])
                        while ($livro = $stmt->fetch(PDO::FETCH_ASSOC)) {

                            // Lógica visual: Adiciona cores diferentes nas badges dependendo do status
                            if ($livro['status'] == 'Disponível') {
                                $classeStatus = 'status-verde';
                            } elseif ($livro['status'] == 'Emprestado' || $livro['status'] == 'Em Reparo') {
                                $classeStatus = 'status-amarelo';
                            } else {
                                $classeStatus = 'status-vermelho';
                            }

                            // Sanitização para o JavaScript não quebrar com aspas simples nos Modais
                            $tituloEscapado = addslashes($livro['titulo']);
                            $autorEscapado = addslashes($livro['autor']);
                            $editoraEscapada = addslashes($livro['editora'] ?? '');
                            $edicaoEscapada = addslashes($livro['edicao'] ?? '');

                            echo "<tr>";
                            echo "<td>{$livro['codigo_barras']}</td>";
                            // A propriedade "title" no HTML cria aquela caixinha de dica ao passar o mouse sobre textos longos
                            echo "<td title='{$livro['cdu']}'>{$livro['cdu']}</td>";
                            echo "<td title='{$livro['titulo']}'>{$livro['titulo']}</td>";
                            echo "<td title='{$livro['autor']}'>{$livro['autor']}</td>";
                            echo "<td title='{$livro['editora']}'>{$livro['editora']}</td>";
                            echo "<td title='{$livro['edicao']}'>{$livro['edicao']}</td>";
                            echo "<td>{$livro['genero']}</td>";
                            echo "<td>{$livro['publico']}</td>";
                            echo "<td title='{$livro['temas']}'>{$livro['temas']}</td>";
                            echo "<td>{$livro['numero_chamada']}</td>";
                            echo "<td><span class='status-badge {$classeStatus}'>{$livro['status']}</span></td>";
                            echo "<td>
                                    <button type='button' class='btn-editar' onclick='abrirModalAcervo(\"{$livro['codigo_barras']}\", \"{$tituloEscapado}\", \"{$autorEscapado}\", \"{$editoraEscapada}\", \"{$edicaoEscapada}\", \"{$livro['cdu']}\", \"{$livro['genero']}\", \"{$livro['publico']}\", \"{$livro['temas']}\", \"{$livro['numero_chamada']}\", \"{$livro['status']}\")'>Editar</button>";

                            // FILTRO DE SEGURANÇA UX: Só exibe o botão Excluir se o exemplar estiver disponível ou já descartado
                            if (in_array($livro['status'], ['Disponível', 'Descartado'])) {
                                echo "<form method='POST' action='#' style='display:inline;' onsubmit=\"return confirm('ATENÇÃO: Deseja realmente excluir este exemplar permanentemente?');\">
                                        <input type='hidden' name='acao_excluir' value='acervo'>
                                        <input type='hidden' name='codigo_barras' value='{$livro['codigo_barras']}'>
                                        <button type='submit' class='btn-excluir'>Excluir</button>
                                      </form>";
                            }

                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section id="cadastro">
            <h2>Cadastrar Novo Exemplar</h2>
            <form id="formCadastro" action="#" method="POST">
                <fieldset>
                    <legend>Dados da Obra</legend>

                    <div class="form-group">
                        <label for="cad_titulo">Título e Subtítulo:</label>
                        <input type="text" id="cad_titulo" name="titulo" placeholder="Ex: Clean Code (Habilidades Práticas do Agile Software)" required>
                    </div>

                    <div class="form-group">
                        <label for="cad_autor">Autor(es):</label>
                        <input type="text" id="cad_autor" name="autor" placeholder="Ex: Robert C. Martin" required>
                    </div>

                    <div style="display:flex; gap:10px;">
                        <div class="form-group" style="flex:1;">
                            <label>Editora:</label>
                            <input type="text" name="editora" placeholder="Ex: Alta Books" required>
                        </div>
                        <div class="form-group" style="flex:1;">
                            <label>Edição:</label>
                            <input type="text" name="edicao" placeholder="Ex: 1ª Edição" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="cad_cdu">CDU:</label>
                        <input type="text" id="cad_cdu" name="cdu" placeholder="Ex: 004 (Computação), 004:66 (A Informática aplicada à Química Industrial)" required>
                    </div>

                    <div class="form-group">
                        <label for="cad_genero">Gênero Principal:</label>
                        <select id="cad_genero" name="genero" required>
                            <option value="" disabled selected>Selecione...</option>
                            <option value="Ação/Aventura">Ação e Aventura</option>
                            <option value="Autoajuda">Autoajuda e Desenvolvimento Pessoal</option>
                            <option value="Ficção Científica/Fantasia">Ficção Científica e Fantasia</option>
                            <option value="Historia/Geografia">História e Geografia</option>
                            <option value="HQs/Mangas">Histórias em Quadrinhos e Mangás</option>
                            <option value="Poesia, Crônicas e Ensaios">Poesia, Crônicas e Ensaios</option>
                            <option value="Romance/Drama">Romance e Drama</option>
                            <option value="Suspense/Policial">Suspense, Policial e Terror</option>
                            <option value="Técnico/Científico">Técnico e Científico</option>
                            <option value="Biografia">Biografia</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="cad_publico">Público-Alvo:</label>
                        <select id="cad_publico" name="publico" required>
                            <option value="" disabled selected>Selecione...</option>
                            <option value="Livre">Infantil</option>
                            <option value="Infanto-juvenil">Infanto-juvenil</option>
                            <option value="Jovem Adulto">Jovem Adulto</option>
                            <option value="Adulto/Geral">Adulto</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="cad_temas">Palavras-chave:</label>
                        <input type="text" id="cad_temas" name="temas" placeholder="Ex: Dengue, Saúde Pública, Epidemia" required>
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Dados do Exemplar Físico</legend>

                    <div class="form-group">
                        <label for="cad_codigo_barras">Código de Barras:</label>
                        <input type="text" id="cad_codigo_barras" name="codigo_barras" placeholder="Ex: 9788550804606" required>
                    </div>

                    <div class="form-group">
                        <label for="cad_numero_chamada">Número de Chamada (Cota):</label>
                        <input type="text" id="cad_numero_chamada" name="numero_chamada" placeholder="Ex: IJ 869.3 R893p 2021" required>
                    </div>

                    <div class="form-group">
                        <label for="cad_status">Status Inicial:</label>
                        <select id="cad_status" name="status" required>
                            <option value="" disabled selected>Selecione...</option>
                            <option value="Disponível" class="status-verde">Disponível</option>
                            <option value="Emprestado" class="status-amarelo">Emprestado</option>
                            <option value="Em Reparo" class="status-amarelo">Em Reparo</option>
                            <option value="Extraviado" class="status-vermelho">Extraviado</option>
                            <option value="Descartado" class="status-vermelho">Descartado</option>
                        </select>
                    </div>
                </fieldset>

                <button type="submit" class="btn-salvar">Salvar no Acervo</button>
            </form>
        </section>

        <section id="leitores">
            <h2>Gestão de Leitores</h2>

            <div class="ferramentas-busca">
                <span class="icone-busca">🔍</span>
                <input type="text" placeholder="Consultar leitor por Nome ou CPF...">
            </div>

            <div class="tabela-container" style="margin-bottom: 40px;">
                <table>
                    <thead>
                        <tr>
                            <th>CPF</th>
                            <th>Nome Completo</th>
                            <th>E-mail</th>
                            <th>Telefone</th>
                            <th>Status</th>
                            <th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $stmt = $pdo->query("SELECT * FROM leitores ORDER BY nome ASC");

                        while ($leitor = $stmt->fetch(PDO::FETCH_ASSOC)) {
                            // Recoloca a formatação no CPF (XXX.XXX.XXX-XX) apenas para a visualização na tela
                            $cpfExibicao = preg_replace("/(\d{3})(\d{3})(\d{3})(\d{2})/", "\$1.\$2.\$3-\$4", $leitor['cpf']);

                            // Formatação dinâmica do Telefone (com 11 ou 10 dígitos)
                            $tel = $leitor['telefone'];
                            $telExibicao = strlen($tel) === 11
                                ? preg_replace("/(\d{2})(\d{5})(\d{4})/", "(\$1) \$2-\$3", $tel)
                                : preg_replace("/(\d{2})(\d{4})(\d{4})/", "(\$1) \$2-\$3", $tel);

                            $classeStatus = $leitor['status'] == 'Ativo' ? 'status-verde' : 'status-vermelho';

                            // Prepara a variável antes para não quebrar o interpretador do VS Code
                            $nomeEscapado = addslashes($leitor['nome']);

                            echo "<tr>";
                            echo "<td>{$cpfExibicao}</td>";
                            echo "<td>{$leitor['nome']}</td>";
                            echo "<td>{$leitor['email']}</td>";
                            echo "<td>{$telExibicao}</td>";
                            echo "<td><span class='status-badge {$classeStatus}'>{$leitor['status']}</span></td>";
                            echo "<td>
                                    <button type='button' class='btn-editar' onclick='abrirModalLeitor(\"{$cpfExibicao}\", \"{$nomeEscapado}\", \"{$leitor['email']}\", \"{$telExibicao}\", \"{$leitor['status']}\")'>Editar</button>";
                            // Botão Quitar Dívida (Só aparece se o Status for Bloqueado)
                            if ($leitor['status'] === 'Bloqueado') {
                                $stmtPerdido = $pdo->prepare("
                                    SELECT a.codigo_barras, a.titulo, a.autor, a.editora, a.edicao 
                                    FROM emprestimos e 
                                    JOIN acervo a ON e.codigo_barras = a.codigo_barras 
                                    WHERE e.cpf_leitor = ? AND e.status = 'Extraviado' 
                                    ORDER BY e.data_emprestimo DESC LIMIT 1
                                ");
                                $stmtPerdido->execute([$leitor['cpf']]);
                                $livroPerdido = $stmtPerdido->fetch();

                                if ($livroPerdido) {
                                    echo "<button type='button' class='btn-salvar' style='margin-left:8px;' 
                                            onclick=\"abrirModalQuitar(
                                                '{$leitor['cpf']}', 
                                                '{$livroPerdido['codigo_barras']}', 
                                                '" . addslashes($livroPerdido['titulo']) . "', 
                                                '" . addslashes($livroPerdido['autor']) . "', 
                                                '" . addslashes($livroPerdido['editora'] ?? '') . "', 
                                                '" . addslashes($livroPerdido['edicao'] ?? '') . "'
                                            )\">
                                        Quitar Dívida
                                    </button>";
                                }
                            }
                            echo "</td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>

            <h2>Cadastrar Novo Leitor</h2>
            <form id="formLeitores" action="index.php" method="POST">
                <fieldset>
                    <legend>Dados Pessoais</legend>

                    <div class="form-group">
                        <label for="leitor_cpf">CPF:</label>
                        <input type="text" id="leitor_cpf" name="cpf" pattern="\d{3}\.?\d{3}\.?\d{3}-?\d{2}" placeholder="Ex: 123.456.789-00" required>
                    </div>

                    <div class="form-group">
                        <label for="leitor_nome">Nome Completo:</label>
                        <input type="text" id="leitor_nome" name="nome" placeholder="Ex: Rodrigo Silva" required>
                    </div>

                    <div class="form-group">
                        <label for="leitor_email">E-mail:</label>
                        <input type="email" id="leitor_email" name="email" placeholder="Ex: rodrigo@email.com" required>
                    </div>

                    <div class="form-group">
                        <label for="leitor_telefone">Telefone:</label>
                        <input type="tel" id="leitor_telefone" name="telefone" pattern="\(?[0-9]{2}\)? ?[0-9]? ?[0-9]{4}-?[0-9]{4}" placeholder="Ex: (79) 99999-9999" required>
                    </div>
                </fieldset>

                <button type="submit" class="btn-salvar">Cadastrar Leitor</button>
            </form>
        </section>

        <section id="configuracoes">
            <h2>Parâmetros do Sistema</h2>
            <form id="formConfiguracoes" action="#" method="POST">
                <fieldset>
                    <legend>Regras de Empréstimo e Penalidades</legend>

                    <div class="form-group">
                        <label for="conf_dias_emprestimo">Dias de Empréstimo:</label>
                        <input type="number" id="conf_dias_emprestimo" name="dias_emprestimo" value="15" min="0" required>
                    </div>

                    <div class="form-group">
                        <label for="conf_limite_livros">Limite Máx. de Livros por Leitor:</label>
                        <input type="number" id="conf_limite_livros" name="limite_livros" value="3" min="1" required>
                    </div>

                    <div class="form-group">
                        <label for="conf_limite_renovacoes">Limite Máx. de Renovações Consecutivas:</label>
                        <input type="number" id="conf_limite_renovacoes" name="limite_renovacoes" value="3" min="0" required>
                    </div>

                    <div class="form-group">
                        <label for="conf_fator_suspensao">Fator de Suspensão (Dias de bloqueio por dia de atraso):</label>
                        <input type="number" id="conf_fator_suspensao" name="fator_suspensao" value="2" min="1" required>
                    </div>
                </fieldset>

                <button type="submit" class="btn-salvar">Atualizar Configurações</button>
            </form>
        </section>
    </main>

    <script src="js/script.js"></script>

    <div id="modalLeitor" class="modal-overlay hidden">
        <div class="modal-content">
            <h2>Editar Cadastro do Leitor</h2>

            <form id="formEditarLeitor" action="index.php" method="POST">
                <input type="hidden" name="acao_form" value="editar_leitor">

                <div class="form-group">
                    <label for="edit_leitor_cpf">CPF (Identificador Inalterável):</label>
                    <input type="text" id="edit_leitor_cpf" name="cpf" readonly>
                </div>

                <div class="form-group">
                    <label for="edit_leitor_nome">Nome Completo:</label>
                    <input type="text" id="edit_leitor_nome" name="nome" required>
                </div>

                <div class="form-group">
                    <label for="edit_leitor_email">E-mail:</label>
                    <input type="email" id="edit_leitor_email" name="email" required>
                </div>

                <div class="form-group">
                    <label for="edit_leitor_telefone">Telefone:</label>
                    <input type="text" id="edit_leitor_telefone" name="telefone" required>
                </div>

                <div class="form-group">
                    <label>Status Atual (Automático):</label>
                    <input type="text" id="edit_leitor_status" readonly>
                </div>

                <div class="form-actions" style="margin-top: 25px;">
                    <button type="submit" class="btn-salvar">Salvar Alterações</button>
                    <button type="button" class="btn-devolver" onclick="fecharModalLeitor()">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="modalAcervo" class="modal-overlay hidden">
        <div class="modal-content" style="max-height: 90vh; overflow-y: auto;">
            <h2>Editar Cadastro do Exemplar</h2>

            <form id="formEditarAcervo" action="index.php" method="POST">
                <input type="hidden" name="acao_form" value="editar_acervo">

                <div class="form-group">
                    <label for="edit_acervo_codigo">Código de Barras (Inalterável):</label>
                    <input type="text" id="edit_acervo_codigo" name="codigo_barras" readonly>
                </div>

                <div class="form-group">
                    <label for="edit_acervo_titulo">Título e Subtítulo:</label>
                    <input type="text" id="edit_acervo_titulo" name="titulo" required>
                </div>

                <div class="form-group">
                    <label for="edit_acervo_autor">Autor(es):</label>
                    <input type="text" id="edit_acervo_autor" name="autor" required>
                </div>

                <div style="display:flex; gap:10px;">
                    <div class="form-group" style="flex:1;">
                        <label>Editora:</label>
                        <input type="text" id="edit_acervo_editora" name="editora" required>
                    </div>
                    <div class="form-group" style="flex:1;">
                        <label>Edição:</label>
                        <input type="text" id="edit_acervo_edicao" name="edicao" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="edit_acervo_cdu">CDU:</label>
                    <input type="text" id="edit_acervo_cdu" name="cdu" required>
                </div>

                <div class="form-group">
                    <label for="edit_acervo_genero">Gênero Principal:</label>
                    <select id="edit_acervo_genero" name="genero" required>
                        <option value="Ação/Aventura">Ação e Aventura</option>
                        <option value="Autoajuda">Autoajuda e Desenvolvimento Pessoal</option>
                        <option value="Ficção Científica/Fantasia">Ficção Científica e Fantasia</option>
                        <option value="Historia/Geografia">História e Geografia</option>
                        <option value="HQs/Mangas">Histórias em Quadrinhos e Mangás</option>
                        <option value="Poesia, Crônicas e Ensaios">Poesia, Crônicas e Ensaios</option>
                        <option value="Romance/Drama">Romance e Drama</option>
                        <option value="Suspense/Policial">Suspense, Policial e Terror</option>
                        <option value="Técnico/Científico">Técnico e Científico</option>
                        <option value="Biografia">Biografia</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="edit_acervo_publico">Público-Alvo:</label>
                    <select id="edit_acervo_publico" name="publico" required>
                        <option value="Livre">Infantil</option>
                        <option value="Infanto-juvenil">Infanto-juvenil</option>
                        <option value="Jovem Adulto">Jovem Adulto</option>
                        <option value="Adulto/Geral">Adulto</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="edit_acervo_temas">Palavras-chave:</label>
                    <input type="text" id="edit_acervo_temas" name="temas" required>
                </div>

                <div class="form-group">
                    <label for="edit_acervo_chamada">Número de Chamada (Cota):</label>
                    <input type="text" id="edit_acervo_chamada" name="numero_chamada" required>
                </div>

                <div class="form-group">
                    <label>Status Atual (Automático):</label>
                    <input type="text" id="edit_acervo_status" readonly>
                </div>

                <div class="form-actions" style="margin-top: 25px;">
                    <button type="submit" class="btn-salvar">Salvar Alterações</button>
                    <button type="button" class="btn-devolver" onclick="fecharModalAcervo()">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

    <div id="modalQuitar" class="modal-overlay hidden">
        <div class="modal-content">
            <h2>Reposição de Livro Extraviado</h2>
            <form method="POST" action="index.php">
                <input type="hidden" name="acao" value="quitar_divida">
                <input type="hidden" name="cpf_leitor" id="quitar_cpf">
                <input type="hidden" name="codigo_antigo" id="quitar_codigo_antigo">

                <fieldset>
                    <legend>Dados do Exemplar Perdido (Cópia Matriz)</legend>
                    <div class="form-group">
                        <label>Título e Autor</label>
                        <input type="text" id="quitar_titulo" readonly>
                    </div>
                    <div style="display:flex; gap:10px;">
                        <div class="form-group" style="flex:1;">
                            <label>Editora</label>
                            <input type="text" name="nova_editora" id="quitar_editora" readonly>
                        </div>
                        <div class="form-group" style="flex:1;">
                            <label>Edição</label>
                            <input type="text" name="nova_edicao" id="quitar_edicao" readonly>
                        </div>
                    </div>
                </fieldset>

                <fieldset style="margin-top:20px;">
                    <legend>Novo Exemplar Físico</legend>
                    <div class="form-group">
                        <label>Bipe o Novo Código de Barras da Etiqueta:</label>
                        <input type="text" name="novo_codigo" required placeholder="Novo código na etiqueta">
                    </div>
                </fieldset>

                <div class="form-actions">
                    <button type="submit" class="btn-salvar">Confirmar Reposição e Desbloquear</button>
                    <button type="button" class="btn-devolver" onclick="document.getElementById('modalQuitar').classList.add('hidden')">Cancelar</button>
                </div>
            </form>
        </div>
    </div>

</body>

</html>