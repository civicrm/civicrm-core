<?php
return CRM_Core_CodeGen_OptionGroup::create('instant_messenger_service', 'a/0004')
  ->addMetadata([
    'title' => ts('Instant Messenger (IM) screen-names'),
    'description' => ts('Commonly-used messaging apps are listed here. Administrators may define as many additional providers as needed.'),
  ])
  ->addValueTable(['label', 'name', 'value'], [
    ['Signal', 'Signal', 1],
    ['WhatsApp', 'WhatsApp', 2],
    ['Telegram', 'Telegram', 3],
    ['Matrix', 'Matrix', 4],
    ['XMPP/Jabber', 'Jabber', 5],
    ['Microsoft Teams', 'Teams', 6],
    ['Discord', 'Discord', 7],
    [ts('Other'), 'Other', 8],
  ])
  ->addDefaults([
    'is_default' => NULL,
  ]);
