<?php
// E-mails that have not left yet. Their text is shown on the FabLab's own computer only: some hold a link that opens
// somebody's account.
require_once __DIR__ . '/../../lib/resa/vue_equipe.php';

[$resa, $compte] = equipe_ouvrir();
$local = courriers::local(RESERVER_URL);
$courriers = $resa->courriers->attente();
$total = $resa->base->valeur('SELECT count(*) FROM courriers');

equipe_debut('E-mails en attente', './');
if ($local) { ?>
<p class="note">Vous êtes sur un ordinateur d’essai : aucun e-mail ne part. Voici ceux que les membres auraient reçus.</p>
<?php } elseif ($courriers !== []) { ?>
<p class="note">Un e-mail part en quelques minutes. Si le serveur de messagerie le refuse, un nouvel essai se fait tout seul, dix minutes après, puis de plus en plus espacé, jusqu’à un par heure. Au bout de 7 jours, l’e-mail est effacé. Si rien ne part, prévenez la personne qui tient le serveur.</p>
<?php }
if ($total > count($courriers)) { ?>
<p>Les <?= count($courriers) ?> derniers sur <?= $total ?> sont affichés.</p>
<?php }
if ($courriers === []) { ?>
<p>Aucun e-mail en attente : tout est parti.</p>
<?php } else { ?>
<ul class="lignes">
<?php foreach ($courriers as $c) { ?>
  <li class="ligne ligne--courrier"><div><h2><?= e($c['sujet']) ?></h2>
    <p>À <?= e($c['destinataire']) ?>, depuis le <?= e(resa_jour($c['cree'])) ?> à <?= resa_heure($c['cree']) ?><?= $local ? '' : ' · ' . ($c['essais'] === 0 ? 'pas encore essayé' : ($c['essais'] === 1 ? 'un essai' : $c['essais'] . ' essais')) ?></p>
<?php if ($local) { ?>
    <details class="deroule"><summary>Lire<span class="invisible"> « <?= e($c['sujet']) ?> »</span></summary>
      <p class="courrier__corps"><?= nl2br((string) preg_replace('~https?://\S+~', '<a href="$0">$0</a>', e($c['corps']))) ?></p></details>
<?php } ?>
  </div></li>
<?php } ?>
</ul>
<?php }
equipe_fin();
