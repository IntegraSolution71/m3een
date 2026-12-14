<?php
$root = $argv[1];
$perms = require "$root/config/m3een/permissions.php";
$roles = require "$root/config/m3een/roles.php";
$ac = $roles['academy']; $pl = $roles['platform'];
$abbr = ['all'=>'All','branch'=>'Branch','own'=>'Own','assigned'=>'Assigned','self'=>'Self','children'=>'Children'];
$out = "# Roles and permissions matrix\n\nGenerated from `config/m3een/permissions.php` and `config/m3een/roles.php` (the code is the source of truth). ";
$out .= "Regenerate with `php docs/tools/roles-matrix.php . > docs/roles-and-permissions.md` after changing either file.\n\n";
$out .= "Each academy gets its own copy of the academy roles when it is created. Owners of institutions can add custom roles (`/manage/roles`). ";
$out .= "Four permissions can only ever be held by the owner: `roles.manage`, `support_access.approve`, `subscription.manage` and `gateways.manage`.\n\n";
$out .= "## Scopes\n\n| Scope | Meaning |\n| --- | --- |\n| All | The whole academy |\n| Branch | The member's branch (institutions) |\n| Own | Courses, classes or records the member owns (for teachers: courses where they are lead instructor, classes they teach) |\n| Assigned | Courses or classes the member is assigned to |\n| Self | The member's own records |\n| Children | Records of the member's verified children (parents) |\n\n";
$out .= "## Academy roles\n\n";
$keys = array_keys($ac);
$head = "| Permission | Description |"; $sep = "| --- | --- |";
foreach ($keys as $k) { $head .= " ".$ac[$k]['name']['en']." |"; $sep .= " --- |"; }
$out .= "Role availability: ";
$av=[]; foreach ($keys as $k) $av[] = $ac[$k]['name']['en'].' ('.implode(', ',$ac[$k]['for']).')';
$out .= implode('; ',$av).".\n\n$head\n$sep\n";
foreach ($perms as $key=>$p) { if ($p[0]!=='academy') continue;
  $row = "| `$key` | {$p[2]} |";
  foreach ($keys as $k) { $g = $ac[$k]['permissions'][$key] ?? null; $row .= ' '.($g ? $abbr[$g] ?? $g : '').' |'; }
  $out .= "$row\n"; }
$out .= "\n## Platform roles (Bedaya staff, admin.m3een.io)\n\nGiven with `php artisan m3een:staff <email> <role>`. Two-factor sign-in is always required.\n\n";
$pk = array_keys($pl); $head = "| Permission | Description |"; $sep="| --- | --- |";
foreach ($pk as $k) { $head .= " ".$pl[$k]['name']['en']." |"; $sep.=" --- |"; }
$out .= "$head\n$sep\n";
foreach ($perms as $key=>$p) { if ($p[0]!=='platform') continue;
  $row = "| `$key` | {$p[2]} |";
  foreach ($pk as $k) $row .= ' '.(in_array($key,$pl[$k]['permissions'],true)?'Yes':'').' |';
  $out .= "$row\n"; }
echo $out;
