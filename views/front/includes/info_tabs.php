<?php
/**
 * views/front/includes/info_tabs.php
 * Onglets du module "Infos et alertes santé" : articles / favoris / alertes.
 * Variables : $t, $activeTab ('infos' | 'info_favorites' | 'info_alerts'), $favCount, $unread
 */
?>
<ul class="inf-tabs" role="tablist">
    <li><a href="index.php?page=infos" class="<?= $activeTab === 'infos' ? 'active' : '' ?>"><i class="icofont-newspaper"></i><?= $t['inf_tab_articles'] ?></a></li>
    <li><a href="index.php?page=info_favorites" class="<?= $activeTab === 'info_favorites' ? 'active' : '' ?>"><i class="icofont-star"></i><?= $t['inf_tab_favorites'] ?> <span class="inf-count"><?= (int) $favCount ?></span></a></li>
    <li><a href="index.php?page=info_alerts" class="<?= $activeTab === 'info_alerts' ? 'active' : '' ?>"><i class="icofont-bell"></i><?= $t['inf_tab_alerts'] ?> <span class="inf-count <?= $unread > 0 ? 'is-alert' : '' ?>"><?= (int) $unread ?></span></a></li>
</ul>
