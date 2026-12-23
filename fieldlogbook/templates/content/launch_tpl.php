<?php
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');
$t=fn($key)=>htmlspecialchars($this->getObject('language','language')->code2Txt('mod_fieldlogbook_'.$key,'fieldlogbook'),ENT_QUOTES,'UTF-8');
?>
<section class="chisimba-form-card">
<h1><?= $t('title') ?></h1>
<h2><?= $t('intro') ?></h2>
<p><?= $t('device') ?></p>
<div class="chisimba-form-actions">
<a class="button" href="<?= htmlspecialchars($this->getResourceUri('index.html','fieldlogbook'),ENT_QUOTES) ?>"><?= $t('open') ?></a>
<?= $this->getObject('contextualhelp','help')->show('fieldlogbook','journal',true) ?>
</div></section>
