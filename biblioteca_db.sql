-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Tempo de geração: 18/06/2026 às 06:03
-- Versão do servidor: 10.4.32-MariaDB
-- Versão do PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Banco de dados: `biblioteca_db`
--

-- --------------------------------------------------------

--
-- Estrutura para tabela `acervo`
--

CREATE TABLE `acervo` (
  `codigo_barras` varchar(50) NOT NULL,
  `cdu` varchar(50) NOT NULL,
  `titulo` varchar(255) NOT NULL,
  `autor` varchar(150) NOT NULL,
  `genero` varchar(50) NOT NULL,
  `publico` varchar(50) NOT NULL,
  `temas` varchar(255) NOT NULL,
  `numero_chamada` varchar(50) NOT NULL,
  `status` enum('Disponível','Emprestado','Em Reparo','Extraviado','Descartado') DEFAULT 'Disponível',
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  `editora` varchar(100) DEFAULT NULL,
  `edicao` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `acervo`
--

INSERT INTO `acervo` (`codigo_barras`, `cdu`, `titulo`, `autor`, `genero`, `publico`, `temas`, `numero_chamada`, `status`, `criado_em`, `editora`, `edicao`) VALUES
('9788532511010', '82-31', 'Harry Potter e a Pedra Filosofal', 'Rowling, J. K.', 'Ficção Científica/Fantasia', 'Infanto-juvenil', 'Hogwarts, Magia, Bruxaria, Aventura', 'IJ 82-31 R893p 2000', 'Extraviado', '2026-06-04 22:46:39', 'Rocco', '1ª Edição'),
('9788542610215', '82-293.2', 'Watchmen (Edição Definitiva)', 'Moore, Alan', 'HQs/Mangas', 'Adulto/Geral', 'Heróis, Distopia, Graphic Novel', 'HQ 82-293 O96a 1986', 'Em Reparo', '2026-06-04 22:48:21', 'Panini Comics', 'Edição Definitiva'),
('9788572327423', '821.134.3(81)-31', 'Dom Casmurro', 'Assis, Machado de', 'Romance/Drama', 'Jovem Adulto', 'Realismo, Traição, Capitu, Rio de Janeiro', '821.134.3 A848d 2002', 'Disponível', '2026-06-18 01:58:21', 'Martin Claret', '2ª Edição'),
('9788576082675', '004.4', 'Clean Code (Habilidades Práticas do Agile Software)', 'Martin, Robert C.', 'Técnico/Científico', 'Adulto/Geral', 'Engenharia de Software, Clean Code, Boas Práticas, Java', '004.4 M381c 2009', 'Disponível', '2026-06-04 22:43:07', 'Alta Books', '1ª Edição');

-- --------------------------------------------------------

--
-- Estrutura para tabela `configuracoes`
--

CREATE TABLE `configuracoes` (
  `id` int(11) NOT NULL DEFAULT 1,
  `dias_emprestimo` int(11) DEFAULT 15,
  `limite_livros` int(11) DEFAULT 3,
  `limite_renovacoes` int(11) DEFAULT 3,
  `fator_suspensao` int(11) DEFAULT 2
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `configuracoes`
--

INSERT INTO `configuracoes` (`id`, `dias_emprestimo`, `limite_livros`, `limite_renovacoes`, `fator_suspensao`) VALUES
(1, 15, 3, 3, 2);

-- --------------------------------------------------------

--
-- Estrutura para tabela `emprestimos`
--

CREATE TABLE `emprestimos` (
  `id` int(11) NOT NULL,
  `codigo_barras` varchar(50) NOT NULL,
  `cpf_leitor` varchar(11) NOT NULL,
  `data_emprestimo` date NOT NULL,
  `data_vencimento` date NOT NULL,
  `data_devolucao` date DEFAULT NULL,
  `status` enum('Ativo','Devolvido','Atrasado') DEFAULT 'Ativo'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `emprestimos`
--

INSERT INTO `emprestimos` (`id`, `codigo_barras`, `cpf_leitor`, `data_emprestimo`, `data_vencimento`, `data_devolucao`, `status`) VALUES
(1, '9788576082675', '07921208439', '2026-06-04', '2026-06-19', '2026-06-04', 'Devolvido'),
(2, '9788572327423', '11122233344', '2026-06-17', '2026-07-02', '2026-06-18', 'Devolvido'),
(3, '9788532511010', '55566677788', '2026-06-17', '2026-07-02', '2026-06-17', '');

-- --------------------------------------------------------

--
-- Estrutura para tabela `leitores`
--

CREATE TABLE `leitores` (
  `cpf` varchar(11) NOT NULL,
  `nome` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `telefone` varchar(20) NOT NULL,
  `status` enum('Ativo','Suspenso','Bloqueado','Inativo') DEFAULT 'Ativo',
  `fim_suspensao` date DEFAULT NULL,
  `perdas` int(11) DEFAULT 0,
  `danos` int(11) DEFAULT 0,
  `criado_em` timestamp NOT NULL DEFAULT current_timestamp(),
  `qtd_infracoes` int(11) DEFAULT 0,
  `ultima_infracao` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Despejando dados para a tabela `leitores`
--

INSERT INTO `leitores` (`cpf`, `nome`, `email`, `telefone`, `status`, `fim_suspensao`, `perdas`, `danos`, `criado_em`, `qtd_infracoes`, `ultima_infracao`) VALUES
('07921208439', 'Fábio Rodrigues', 'fabio.rodrigues@gmail.com', '79991227495', 'Ativo', NULL, 0, 0, '2026-06-04 21:46:25', 0, NULL),
('08139206391', 'Jamile Mendez', 'jamil&364M@gmail.com', '81992734566', 'Ativo', NULL, 0, 0, '2026-06-04 21:50:26', 0, NULL),
('11122233344', 'Ana Beatriz Santos', 'ana.beatriz@email.com', '79988776655', 'Ativo', NULL, 0, 0, '2026-06-18 01:55:18', 0, NULL),
('55566677788', 'Carlos Eduardo de Oliveira', 'carlos.edu@email.com', '79999887766', 'Bloqueado', NULL, 0, 0, '2026-06-18 02:02:03', 0, NULL),
('99988877766', 'Mariana Costa Souza', 'mari.costa@email.com', '79977665544', 'Ativo', NULL, 0, 0, '2026-06-18 02:23:18', 0, NULL);

--
-- Índices para tabelas despejadas
--

--
-- Índices de tabela `acervo`
--
ALTER TABLE `acervo`
  ADD PRIMARY KEY (`codigo_barras`);

--
-- Índices de tabela `configuracoes`
--
ALTER TABLE `configuracoes`
  ADD PRIMARY KEY (`id`);

--
-- Índices de tabela `emprestimos`
--
ALTER TABLE `emprestimos`
  ADD PRIMARY KEY (`id`),
  ADD KEY `codigo_barras` (`codigo_barras`),
  ADD KEY `cpf_leitor` (`cpf_leitor`);

--
-- Índices de tabela `leitores`
--
ALTER TABLE `leitores`
  ADD PRIMARY KEY (`cpf`);

--
-- AUTO_INCREMENT para tabelas despejadas
--

--
-- AUTO_INCREMENT de tabela `emprestimos`
--
ALTER TABLE `emprestimos`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- Restrições para tabelas despejadas
--

--
-- Restrições para tabelas `emprestimos`
--
ALTER TABLE `emprestimos`
  ADD CONSTRAINT `emprestimos_ibfk_1` FOREIGN KEY (`codigo_barras`) REFERENCES `acervo` (`codigo_barras`),
  ADD CONSTRAINT `emprestimos_ibfk_2` FOREIGN KEY (`cpf_leitor`) REFERENCES `leitores` (`cpf`);

DELIMITER $$
--
-- Eventos
--
CREATE DEFINER=`root`@`localhost` EVENT `limpa_inativos_lgpd` ON SCHEDULE EVERY 1 MONTH STARTS '2026-07-01 00:00:00' ON COMPLETION NOT PRESERVE ENABLE DO UPDATE leitores 
  SET status = 'Inativo',
      nome = 'Leitor Anonimizado (LGPD)',
      email = 'inativo@biblioteca',
      telefone = '00000000000'
  WHERE status != 'Bloqueado'
    AND cpf NOT IN (SELECT cpf_leitor FROM emprestimos WHERE status = 'Ativo')
    AND cpf IN (
        SELECT cpf_leitor FROM emprestimos
        GROUP BY cpf_leitor
        HAVING MAX(data_devolucao) <= DATE_SUB(CURDATE(), INTERVAL 5 YEAR)
    )$$

DELIMITER ;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
