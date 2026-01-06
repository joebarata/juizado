<?php
if (!defined('ABSPATH')) exit;

global $wpdb;
$tabela_adv = 'advogados';
$msg = '';

/* --- LÓGICA DE PROCESSAMENTO (POST) --- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crm_adv_action'])) {
    $acao = $_POST['crm_adv_action'];
    
    // 1. Salvar ou Atualizar Membro da Equipe
    if ($acao === 'save_adv') {
        $id = isset($_POST['id']) ? intval($_POST['id']) : null;
        $dados = [
            'nome'         => sanitize_text_field($_POST['nome']),
            'email'        => sanitize_email($_POST['email']),
            'nivel'        => sanitize_text_field($_POST['nivel']),
            'oab'          => sanitize_text_field($_POST['oab'] ?? ''),
            'especialidade'=> sanitize_text_field($_POST['especialidade'] ?? '')
        ];
        
        if (!empty($_POST['senha'])) {
            $dados['senha'] = password_hash($_POST['senha'], PASSWORD_DEFAULT);
        }

        if ($id) {
            $wpdb->update($tabela_adv, $dados, ['id' => $id]);
            $msg = "✅ Dados do colaborador atualizados!";
        } else {
            $wpdb->insert($tabela_adv, $dados);
            $msg = "✅ Novo membro adicionado à equipe!";
        }
        echo "<script>alert('$msg'); window.location.href='admin.php?page=crm-advogados';</script>";
        exit;
    }
}

/* --- EXCLUSÃO COM CONFIRMAÇÃO --- */
if (isset($_GET['del_adv'])) {
    $wpdb->delete($tabela_adv, ['id' => intval($_GET['del_adv'])]);
    echo "<script>alert('Membro removido com sucesso.'); window.location.href='admin.php?page=crm-advogados';</script>";
    exit;
}

/* --- BUSCA DE DADOS --- */
$equipe = $wpdb->get_results("SELECT * FROM $tabela_adv ORDER BY nome ASC", ARRAY_A);
?>

<link rel="stylesheet" href="https://unpkg.com/@picocss/pico@latest/css/pico.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

<style>
    #wpcontent { background: #0a0a18 !important; padding-left: 0 !important; }
    .crm-wrapper { color: #e2e8f0; padding: 25px; font-family: 'Segoe UI', sans-serif; background: radial-gradient(circle at top right, #1a1a3a, #0a0a18); min-height: 100vh; }
    .glass-card { background: rgba(26, 26, 46, 0.7); backdrop-filter: blur(15px); border: 1px solid rgba(255,255,255,0.1); border-radius: 20px; padding: 2rem; margin-bottom: 2rem; }
    
    .team-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; }
    .adv-card { background: rgba(255,255,255,0.03); border: 1px solid #2d2d42; border-radius: 18px; padding: 1.5rem; position: relative; transition: 0.3s; }
    .adv-card:hover { transform: translateY(-5px); border-color: #7c3aed; box-shadow: 0 10px 30px rgba(124, 58, 237, 0.2); }
    
    .adv-info h3 { margin: 0; color: #fff; font-size: 1.2rem; }
    .adv-badge { font-size: 0.7rem; padding: 4px 10px; border-radius: 20px; text-transform: uppercase; font-weight: bold; margin-bottom: 10px; display: inline-block; }
    .badge-admin { background: rgba(239, 68, 68, 0.2); color: #ef4444; }
    .badge-adv { background: rgba(6, 214, 160, 0.2); color: #06d6a0; }
    .badge-est { background: rgba(59, 130, 246, 0.2); color: #3b82f6; }
    
    input, select { background: rgba(15, 15, 35, 0.8) !important; color: white !important; border: 1px solid #2d2d42 !important; border-radius: 10px !important; }
    .btn-main { background: #7c3aed; border: none; color: white; padding: 12px 20px; border-radius: 10px; cursor: pointer; font-weight: 600; transition: 0.3s; }
    .btn-main:hover { background: #8b5cf6; }

    .crm-modal { display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.85); z-index:9999; align-items:center; justify-content:center; }
    .modal-box { background:#16162a; padding:30px; border-radius:20px; width:90%; max-width:550px; border:1px solid #2d2d42; box-shadow: 0 20px 50px rgba(0,0,0,0.5); }
    .card-actions { position: absolute; top: 15px; right: 15px; display: flex; gap: 10px; }
    .card-actions i { cursor: pointer; color: #94a3b8; transition: 0.2s; }
    .card-actions i:hover { color: #fff; }
</style>

<div class="crm-wrapper">
    <header style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
        <div>
            <h1><i class="fas fa-user-tie" style="color:var(--primary)"></i> Gestão de Equipe</h1>
            <p style="color: #94a3b8;">Cadastre e gerencie os advogados e estagiários do escritório.</p>
        </div>
        <button class="btn-main" onclick="openAdvModal()"><i class="fas fa-plus"></i> Novo Membro</button>
    </header>

    <div class="team-grid">
        <?php foreach($equipe as $a): ?>
        <div class="adv-card" 
             data-id="<?= $a['id'] ?>" 
             data-nome="<?= esc_attr($a['nome']) ?>" 
             data-email="<?= esc_attr($a['email']) ?>" 
             data-oab="<?= esc_attr($a['oab'] ?? '') ?>" 
             data-esp="<?= esc_attr($a['especialidade'] ?? '') ?>"
             data-nivel="<?= $a['nivel'] ?>">
            
            <div class="card-actions">
                <i class="fas fa-edit" onclick="editAdv(this)" title="Editar"></i>
                <i class="fas fa-trash-alt" style="color:#ef4444" onclick="deleteAdv(<?= $a['id'] ?>)" title="Remover"></i>
            </div>

            <div class="adv-info">
                <?php 
                    $badge_class = ($a['nivel'] === 'admin') ? 'badge-admin' : (($a['nivel'] === 'estagiario') ? 'badge-est' : 'badge-adv');
                ?>
                <span class="adv-badge <?= $badge_class ?>"><?= esc_html($a['nivel']) ?></span>
                <h3><?= esc_html($a['nome']) ?></h3>
                <p style="font-size: 0.85rem; color: #94a3b8; margin: 5px 0;">
                    <i class="fas fa-envelope"></i> <?= esc_html($a['email']) ?><br>
                    <i class="fas fa-id-card"></i> OAB: <?= esc_html($a['oab'] ?: 'Não informada') ?>
                </p>
                <div style="margin-top: 10px; font-size: 0.8rem; background: rgba(124, 58, 237, 0.1); padding: 5px 10px; border-radius: 6px; display: inline-block;">
                    <i class="fas fa-star"></i> <?= esc_html($a['especialidade'] ?: 'Geral') ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<div id="mAdv" class="crm-modal">
    <div class="modal-box">
        <h3 id="mTitle">Adicionar Membro</h3>
        <form method="POST">
            <input type="hidden" name="crm_adv_action" value="save_adv">
            <input type="hidden" name="id" id="mId">
            
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                <div class="f-group">
                    <label>Nome Completo</label>
                    <input type="text" name="nome" id="mNome" required>
                </div>
                <div class="f-group">
                    <label>E-mail (Acesso)</label>
                    <input type="email" name="email" id="mEmail" required>
                </div>
                <div class="f-group">
                    <label>OAB</label>
                    <input type="text" name="oab" id="mOab" placeholder="Ex: 123.456/SP">
                </div>
                <div class="f-group">
                    <label>Nível</label>
                    <select name="nivel" id="mNivel">
                        <option value="advogado">Advogado Parceiro</option>
                        <option value="estagiario">Estagiário</option>
                        <option value="admin">Administrador</option>
                    </select>
                </div>
                <div class="f-group">
                    <label>Especialidade</label>
                    <input type="text" name="especialidade" id="mEsp" placeholder="Ex: Civil, Trabalhista">
                </div>
                <div class="f-group">
                    <label>Senha</label>
                    <input type="password" name="senha" placeholder="Nova senha...">
                </div>
            </div>

            <div style="margin-top: 25px; display: flex; gap: 10px;">
                <button type="submit" class="btn-main" style="flex: 2;">Salvar Registro</button>
                <button type="button" class="btn-main" style="background:transparent; border: 1px solid #2d2d42; flex: 1;" onclick="closeAdvModal()">Cancelar</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAdvModal() {
    document.getElementById('mTitle').innerText = 'Adicionar Membro';
    document.getElementById('mId').value = '';
    document.getElementById('mNome').value = '';
    document.getElementById('mEmail').value = '';
    document.getElementById('mOab').value = '';
    document.getElementById('mEsp').value = '';
    document.getElementById('mAdv').style.display = 'flex';
}

function editAdv(el) {
    const card = el.closest('.adv-card');
    document.getElementById('mTitle').innerText = 'Editar Membro';
    document.getElementById('mId').value = card.getAttribute('data-id');
    document.getElementById('mNome').value = card.getAttribute('data-nome');
    document.getElementById('mEmail').value = card.getAttribute('data-email');
    document.getElementById('mOab').value = card.getAttribute('data-oab');
    document.getElementById('mEsp').value = card.getAttribute('data-esp');
    document.getElementById('mNivel').value = card.getAttribute('data-nivel');
    document.getElementById('mAdv').style.display = 'flex';
}

function closeAdvModal() { document.getElementById('mAdv').style.display = 'none'; }

function deleteAdv(id) {
    if (confirm("ATENÇÃO: Deseja realmente remover este membro? O acesso dele ao sistema será bloqueado imediatamente.")) {
        window.location.href = "admin.php?page=crm-advogados&del_adv=" + id;
    }
}
</script>