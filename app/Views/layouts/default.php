<?php
if (empty($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

use App\Components\Header;
use App\Components\Footer;

?>

<!DOCTYPE html>
<html>

<head>
	<meta charset="UTF-8">
	<title><?= $title ?></title>
	<link rel="icon" href="<?= asset('resources/logo.png') ?>" type="image/png">
	<link rel="stylesheet" href="<?= asset('styles/reset.css') ?>">
	<link rel="stylesheet" href="<?= asset('styles/global.css') ?>">
	<link rel="stylesheet" href="<?= asset('styles/components.css') ?>">
</head>

<body>
	<?php
    	echo Header::make();
	?>

	<?= $content ?>

	<?php
		echo Footer::make();
	?>
</body>
</html>