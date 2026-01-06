<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$tabela_docs = 'documentos_modelos';
$tabela_cli  = 'clientes';

/* --- LÓGICA DE PROCESSAMENTO (POST) --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crm_doc_action'])) {
    $acao = $_POST['crm_doc_action'];
    
    // 1. Salvar ou Atualizar Modelo de Documento
    if ($acao === 'save_template') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : null;
        $dados = [
            'titulo'   => sanitize_text_field($_POST['titulo']),
            'conteudo' => wp_kses_post($_POST['conteudo']),
            'tipo'     => sanitize_text_field($_POST['tipo'])
        ];

        if ($id) {
            $wpdb->update($tabela_docs, $dados, ['id' => $id]);
            $msg = "Modelo atualizado com sucesso!";
        } else {
            $wpdb->insert($tabela_docs, $dados);
            $msg = "Novo modelo de documento criado!";
        }
        echo "<script>alert('$msg'); window.location.href='admin.php?page=crm-documentos';</script>";
        exit;
    }
}

/* --- EXCLUSÃO --- */
if (isset($_GET['del_doc'])) {
    $wpdb->delete($tabela_docs, ['id' => intval($_GET['del_doc'])]);
    echo "<script>alert('Modelo removido.'); window.location.href='admin.php?page=crm-documentos';</script>";
    exit;
}

/* --- BUSCA DE DADOS --- */
$modelos  = $wpdb->get_results("SELECT * FROM $tabela_docs ORDER BY titulo ASC", ARRAY_A);
$clientes = $wpdb->get_results("SELECT id, nome FROM $tabela_cli ORDER BY nome ASC", ARRAY_A);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 25px; font-family: 'Segoe UI', sans-serif; background: radial-gradient(circle at top right, #1a1a3a, #0a0a18); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(15px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 2rem; margin-bottom: 2rem; }
    
    input, select, textarea { background: rgba(15, 15, 35, 0.8) !important; color: white !important; border: 1px solid #2d2d42 !important; border-radius: 10px !important; }
    .btn-main { background: #7c3aed; border: none; color: white; padding: 12px 25px; border-radius: 10px; cursor: pointer; font-weight: 600; transition: 0.3s; }
    .btn-main:hover { background: #8b5cf6; }

    .doc-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 1.5rem; }
    .doc-item { background: rgba(255,255,255,0.03); border: 1px solid #2d2d42; border-radius: 18px; padding: 1.5rem; transition: 0.3s; position: relative; }
    .doc-item:hover { border-color: #06d6a0; transform: translateY(-5px); }
    
    .tag-hint { font-size: 0.75rem; color: #94a3b8; background: rgba(124, 58, 237, 0.1); padding: 2px 6px; border-radius: 4px; margin-right: 5px; }
    
    .crm-modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.9); z-index:9999; align-items:center; justify-content:center; }
    .modal-box { background:#1a1a2e; padding:30px; border-radius:20px; width:95%; max-width:900px; border:1px solid #2d2d42; max-height: 90vh; overflow-y: auto; }
</style>

<div class="crm-wrapper">
    <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
        <div>
            <h1><i class="fas fa-file-contract" style="color:#f59e0b"></i> Gerador de Documentos</h1>
            <p style="color: #94a3b8;">Crie modelos inteligentes e gere PDFs personalizados em segundos.</p>
        </div>
        <div style="display:flex; gap:10px;">
            <button class="btn-main" style="background:#06d6a0" onclick="openGenModal()"><i class="fas fa-magic"></i> Gerar para Cliente</button>
            <button class="btn-main" onclick="openDocModal()"><i class="fas fa-plus"></i> Novo Modelo</button>
        </div>
    </header>

    <div class="glass-card">
        <h3>Seus Modelos de Templates</h3>
        <div class="doc-grid">
            <?php foreach($modelos as $m): ?>
            <div class="doc-item">
                <div style="font-size: 2rem; margin-bottom: 15px; color: #7c3aed;"><i class="far fa-file-alt"></i></div>
                <h4><?= esc_html($m['titulo']) ?></h4>
                <p style="font-size: 0.8rem; color: #94a3b8;">Tipo: <?= esc_html($m['tipo']) ?></p>
                <div style="display:flex; gap:15px; margin-top:15px;">
                    <i class="fas fa-edit" style="cursor:pointer" onclick="editDoc(<?= htmlspecialchars(json_encode($m)) ?>)"></i>
                    <i class="fas fa-trash-alt" style="color:#ef4444; cursor:pointer" onclick="deleteDoc(<?= $m['id'] ?>)"></i>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="glass-card">
        <h3><i class="fas fa-code"></i> Tags Disponíveis para o Template</h3>
        <p style="font-size: 0.9rem;">Use estas tags no corpo do texto para que o sistema substitua pelos dados reais:</p>
        <span class="tag-hint">{{nome_cliente}}</span>
        <span class="tag-hint">{{cpf_cliente}}</span>
        <span class="tag-hint">{{endereco_cliente}}</span>
        <span class="tag-hint">{{cidade_cliente}}</span>
        <span class="tag-hint">{{data_hoje}}</span>
    </div>
</div>

<div id="mDoc" class="crm-modal">
    <div class="modal-box">
        <h3 id="modalDocTitle">Configurar Modelo</h3>
        <form method="POST">
            <input type="hidden" name="crm_doc_action" value="save_template">
            <input type="hidden" name="id" id="docId">
            
            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 15px;">
                <input type="text" name="titulo" id="docTitulo" placeholder="Título do Modelo (Ex: Procuração Ad Judicia)" required>
                <select name="tipo" id="docTipo">
                    <option value="Procuração">Procuração</option>
                    <option value="Contrato">Contrato</option>
                    <option value="Declaração">Declaração</option>
                </select>
            </div>

            <label style="margin-top:15px;">Conteúdo do Documento (Use as Tags)</label>
            <textarea name="conteudo" id="docConteudo" rows="12" style="font-family: serif; font-size: 1.1rem; line-height: 1.6;"></textarea>

            <div style="margin-top:20px; display:flex; gap:10px;">
                <button type="submit" class="btn-main" style="flex:2;">Salvar Modelo</button>
                <button type="button" class="btn-main" style="background:transparent; border: 1px solid #2d2d42; flex:1;" onclick="closeDocModal()">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<div id="mGen" class="crm-modal">
    <div class="modal-box" style="max-width: 500px;">
        <h3><i class="fas fa-magic"></i> Automação de Documento</h3>
        <label>1. Escolha o Cliente</label>
        <select id="genCliente">
            <option value="">Selecionar...</option>
            <?php foreach($clientes as $c): ?>
                <option value="<?= $c['id'] ?>"><?= esc_html($c['nome']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>2. Escolha o Modelo</label>
        <select id="genModelo">
            <option value="">Selecionar...</option>
            <?php foreach($modelos as $m): ?>
                <option value="<?= $m['id'] ?>"><?= esc_html($m['titulo']) ?></option>
            <?php endforeach; ?>
        </select>

        <button class="btn-main" style="margin-top:20px; width:100%;" onclick="processGeneration()">Gerar e Visualizar</button>
        <button type="button" class="btn-main" style="background:transparent; border: 1px solid #2d2d42; margin-top:10px; width:100%;" onclick="closeGenModal()">Fechar</button>
    </div>
</div>

<script>
function openDocModal() {
    document.getElementById('modalDocTitle').innerText = 'Novo Modelo';
    document.getElementById('docId').value = '';
    document.getElementById('docTitulo').value = '';
    document.getElementById('docConteudo').value = '';
    document.getElementById('mDoc').style.display = 'flex';
}

function editDoc(data) {
    document.getElementById('modalDocTitle').innerText = 'Editar Modelo';
    document.getElementById('docId').value = data.id;
    document.getElementById('docTitulo').value = data.titulo;
    document.getElementById('docConteudo').value = data.conteudo;
    document.getElementById('docTipo').value = data.tipo;
    document.getElementById('mDoc').style.display = 'flex';
}

function closeDocModal() { document.getElementById('mDoc').style.display = 'none'; }
function openGenModal() { document.getElementById('mGen').style.display = 'flex'; }
function closeGenModal() { document.getElementById('mGen').style.display = 'none'; }

function deleteDoc(id) {
    if (confirm("Deseja apagar este modelo de documento definitivamente?")) {
        window.location.href = "admin.php?page=crm-documentos&del_doc=" + id;
    }
}

function processGeneration() {
    const cli = document.getElementById('genCliente').value;
    const mod = document.getElementById('genModelo').value;
    if(!cli || !mod) return alert("Selecione cliente e modelo!");
    
    // Aqui abrimos a lógica de geração de PDF adaptada para WordPress
    alert("Iniciando processamento inteligente... O documento será preenchido com os dados do banco.");
    window.open(`admin.php?page=crm-clientes&pdf_gen=1&cli_id=${cli}&mod_id=${mod}`, '_blank');
}
</script>