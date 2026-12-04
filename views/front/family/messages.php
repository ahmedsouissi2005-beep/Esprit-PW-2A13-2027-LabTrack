<?php
/**
 * views/front/family/messages.php - onglet "Messages"
 * Discussion privée de la famille (visible seulement par ses comptes membres), façon WhatsApp :
 *  - mes messages : ✓ envoyé, ✓✓ distribué (reçu par tous), ✓✓ bleu vu par tous ; un clic sur les coches
 *    montre le détail par personne (reçu / vu à quelle heure) ;
 *  - menu ⋮ : « Supprimer pour moi » (tout message) et « Supprimer pour tout le monde » (mon message
 *    pendant 48 h, ou tout message pour le gestionnaire) : les autres voient « Ce message a été supprimé ».
 * La liste se met à jour toute seule (assets/front/js/family-chat.js) tant que la page est affichée.
 * Variables : $messages (+ celles de family_view.php)
 */
$myUserId = (int) $_SESSION['user_id'];
$ticks = ['sent' => '✓', 'delivered' => '✓✓', 'seen' => '✓✓'];
$fmt = fn(?string $dt) => $dt ? date('d/m H:i', strtotime($dt)) : '';
?>
<div class="lt-card lt-card-compact">
    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3">
        <h4 class="title-color mb-0"><i class="icofont-chat mr-2"></i><?= $t['fam_messages_title'] ?></h4>
        <!-- Affiché par family-notify.js seulement si le navigateur sait faire des notifications et n'a pas encore répondu -->
        <button type="button" class="btn btn-sm btn-outline-secondary lt-notify-btn" id="famNotifyBtn" hidden
                data-denied="<?= e($t['fam_notify_denied']) ?>" data-on="<?= e($t['fam_notify_on']) ?>">🔔 <?= $t['fam_notify_btn'] ?></button>
    </div>
    <div class="lt-msg-list" id="famChat" aria-live="polite">
        <?php if (empty($messages)): ?>
            <p class="text-muted"><?= $t['fam_no_messages'] ?></p>
        <?php endif; ?>
        <?php foreach ($messages as $msg):
            $mine = (int) $msg['user_id'] === $myUserId;
            $deleted = !empty($msg['supprime_at']);
            if ($deleted) {
                $deletedText = (int) $msg['supprime_par'] !== (int) $msg['user_id'] ? $t['fam_msg_deleted_manager']
                    : ($mine ? $t['fam_msg_deleted_by_me'] : $t['fam_msg_deleted']);
            } ?>
            <div class="lt-msg <?= $mine ? 'is-mine' : '' ?>" data-id="<?= (int) $msg['id'] ?>">
                <?= adminAvatar((int) $msg['user_id'], $msg['nom'], $msg['avatar'], 'lt-msg-avatar') ?>
                <div class="lt-msg-bubble <?= $deleted ? 'is-deleted' : '' ?>">
                    <div class="lt-msg-meta">
                        <strong><?= e($msg['nom']) ?></strong> · <?= e(substr($msg['created_at'], 0, 16)) ?>
                        <details class="lt-msg-menu">
                            <summary title="<?= e($t['fam_msg_options']) ?>" aria-label="<?= e($t['fam_msg_options']) ?>">⋮</summary>
                            <div class="lt-msg-menu-list">
                                <form method="POST" action="index.php?page=family_message_delete" data-chat-confirm="<?= e($t['fam_confirm_delete_me']) ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="family_id" value="<?= $family->getId() ?>">
                                    <input type="hidden" name="message_id" value="<?= (int) $msg['id'] ?>">
                                    <input type="hidden" name="mode" value="me">
                                    <button type="submit"><?= $t['fam_msg_delete_me'] ?></button>
                                </form>
                                <?php if ($msg['can_delete_all']): ?>
                                    <form method="POST" action="index.php?page=family_message_delete" data-chat-confirm="<?= e($t['fam_confirm_delete_all']) ?>">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="family_id" value="<?= $family->getId() ?>">
                                        <input type="hidden" name="message_id" value="<?= (int) $msg['id'] ?>">
                                        <input type="hidden" name="mode" value="all">
                                        <button type="submit" class="is-danger"><?= $t['fam_msg_delete_all'] ?></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </details>
                    </div>
                    <?php if ($deleted): ?>
                        <div class="lt-msg-text"><i class="icofont-ban mr-1"></i><?= e($deletedText) ?></div>
                    <?php else: ?>
                        <div class="lt-msg-text"><?= nl2br(e($msg['contenu'])) ?></div>
                    <?php endif; ?>
                    <?php if ($mine && !$deleted): ?>
                        <details class="lt-msg-info">
                            <summary class="lt-tick is-<?= e($msg['status']) ?>" title="<?= e($t['fam_msg_status_' . $msg['status']]) ?>">
                                <?= $ticks[$msg['status']] ?><span class="sr-only"> <?= $t['fam_msg_status_' . $msg['status']] ?></span>
                            </summary>
                            <div class="lt-msg-info-list">
                                <strong><?= $t['fam_msg_info_title'] ?></strong>
                                <?php if (empty($msg['receipts'])): ?>
                                    <div><?= $t['fam_msg_info_nobody'] ?></div>
                                <?php endif; ?>
                                <?php foreach ($msg['receipts'] as $r): ?>
                                    <div>
                                        <b><?= e($r['nom']) ?></b> :
                                        <?php if ($r['vu_at']): ?><span class="lt-tick is-seen">✓✓</span> <?= sprintf($t['fam_msg_info_seen'], e($fmt($r['vu_at']))) ?>
                                        <?php elseif ($r['recu_at']): ?><span class="lt-tick">✓✓</span> <?= sprintf($t['fam_msg_info_delivered'], e($fmt($r['recu_at']))) ?>
                                        <?php else: ?><span class="lt-tick">✓</span> <?= $t['fam_msg_info_waiting'] ?><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <form class="mt-3" method="POST" action="index.php?page=family_message" <?= validationAttrs($t) ?>>
        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
        <input type="hidden" name="family_id" value="<?= $family->getId() ?>">
        <label for="contenu" class="sr-only"><?= $t['fam_message_label'] ?></label>
        <textarea id="contenu" name="contenu" class="form-control mb-2" rows="3" maxlength="1000" required
                  placeholder="<?= e($t['fam_message_placeholder']) ?>"><?= e($old['contenu'] ?? '') ?></textarea>
        <button type="submit" class="btn btn-main btn-round-full"><?= $t['fam_btn_send'] ?> <i class="icofont-paper-plane ml-2"></i></button>
    </form>
</div>
<script src="<?= e(asset('assets/front/js/family-chat.js')) ?>" defer></script>
