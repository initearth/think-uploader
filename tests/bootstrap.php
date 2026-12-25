<?php

declare(strict_types=1);

use Initearth\ThinkEnums\contract\EnumLabeler;
use Initearth\ThinkResponse\Service as ResponseService;
use Initearth\ThinkResponse\support\NullEnumLabeler;
use Initearth\ThinkUploader\Service as UploaderService;
use think\App;
use think\Config;
use think\Container;
use think\Lang;
use think\Request;

$autoload = dirname(__DIR__).'/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "请先运行 composer install\n");
    exit(1);
}

require $autoload;

$app = new App(dirname(__DIR__));
Container::setInstance($app);
$app->instance('app', $app);

$config = new Config($app->getConfigPath(), $app->getConfigExt());
$config->set(['uploader' => require dirname(__DIR__).'/src/config.php']);
$app->instance('config', $config);

$lang = new Lang($app);
$lang->setLangSet('zh-cn');
$app->instance('lang', $lang);

$app->instance('request', new Request());

\think\Validate::maker(static function (\think\Validate $validate) use ($app): void {
    $validate->setLang($app->lang);
    $validate->setRequest($app->request);
});

$app->instance(EnumLabeler::class, new NullEnumLabeler());
(new ResponseService($app))->register();
(new UploaderService($app))->register();
