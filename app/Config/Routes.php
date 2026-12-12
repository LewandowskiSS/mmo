<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
// Главная — панель игры
$routes->get('/', 'Game::index');

// Город
$routes->get('town', 'Town::index');
$routes->get('town/bank', 'Town::bank');
$routes->get('hut', 'Town::hut');
$routes->get('walk', 'Game::walkPage');

// Приют: суточный фонд пожертвований и баффы Путешествия
$routes->get('orphanage', 'OrphanageController::index');
$routes->get('orphanage/status', 'OrphanageController::status');
$routes->post('orphanage/donate', 'OrphanageController::donate');
$routes->get('town/orphanage', 'OrphanageController::index');

$routes->get('view/(:num)', 'Profile::view/$1');
$routes->post('view/(:num)/comment', 'Profile::addComment/$1');
$routes->post('view/(:num)/comment/(:num)/like', 'Profile::toggleLike/$1/$2');
$routes->post('view/(:num)/comment/(:num)/pin', 'Profile::pinComment/$1/$2');
$routes->post('view/(:num)/comment/(:num)/delete', 'Profile::deleteComment/$1/$2');
$routes->get('view/(:num)/comments', 'Profile::comments/$1');
$routes->post('profile/bio', 'Profile::saveBio');

// Страница управления персонажем
$routes->get('user/character', 'CharacterController::index');
$routes->post('user/character/allocate', 'CharacterController::allocate');
$routes->post('user/character/motto', 'CharacterController::motto');
$routes->post('user/character/rename', 'CharacterController::rename');
$routes->post('user/character/number', 'CharacterController::number');

// Косметика профиля (фоны и аватары): смена из доступного каталога
$routes->post('character/set-cosmetic', 'CharacterController::setCosmetic');
$routes->post('user/character/cosmetic', 'CharacterController::setCosmetic');
$routes->get('game/character', 'CharacterController::index');

// Цвет никнейма
$routes->get('user/character/username-colour', 'CharacterController::username_colour');
$routes->post('user/character/username-colour/create', 'CharacterController::createUsernameColour');
$routes->post('user/character/username-colour/reset', 'CharacterController::resetUsernameColour');
$routes->post('user/character/username-colour/(:num)', 'CharacterController::toggleUsernameColour/$1');
$routes->post('user/character/username-colour/(:num)/delete', 'CharacterController::deleteUsernameColour/$1');

// Изумрудный магазин
$routes->get('emerald-store', 'EmeraldStoreController::index');
$routes->post('emerald-store/buy', 'EmeraldStoreController::buy');

// Авторизация
$routes->get('login', 'Auth::login');
$routes->post('login', 'Auth::login');
$routes->get('register', 'Auth::register');
$routes->post('register', 'Auth::register');
$routes->get('logout', 'Auth::logout');

// Игровые действия
$routes->post('game/walk', 'Game::walk');
$routes->post('game/walk-batch', 'Game::walkBatch');
$routes->get('game/walk/potions', 'Game::walkPotions');
$routes->post('game/skip', 'Game::skip');
$routes->get('game/battle', 'Game::battle');

// Бой (сессионные URL по SHA-256 хэшу сессии)
$routes->get('battle/(:segment)', 'BattleController::show/$1');
$routes->post('battle/(:segment)/attack', 'BattleController::attack/$1');
$routes->post('battle/(:segment)/flee', 'BattleController::flee/$1');
$routes->post('battle/(:segment)/generate', 'BattleController::generate/$1');
$routes->post('game/rest', 'Game::rest');
$routes->get('game/state', 'Game::state');
$routes->get('game/inventory', 'Game::inventory');
$routes->get('game/inventoryItems', 'Game::inventoryItems');
$routes->post('game/equip', 'Game::equip');
$routes->post('game/unequip', 'Game::unequip');
$routes->post('game/use', 'Game::useItem');
$routes->post('game/sell', 'Game::sell');
$routes->post('game/sellSelected', 'Game::sellSelected');
$routes->get('game/shop', 'Game::shop');
$routes->get('game/shop/(:segment)', 'Game::shopCategory/$1');
$routes->post('game/buy', 'Game::buy');
$routes->get('game/leaderboard', 'Game::leaderboard');
$routes->get('game/tasks', 'Game::tasks');
$routes->get('game/tasksState', 'Game::tasksState');
$routes->post('game/claimTask', 'Game::claimTask');
$routes->post('game/claimMilestone', 'Game::claimMilestone');
$routes->post('game/refreshTasks', 'Game::refreshTasks');
$routes->get('game/healer', 'Game::healer');
$routes->post('game/heal', 'Game::heal');
$routes->get('game/chests', 'Game::chests');
$routes->post('game/openChest', 'Game::openChest');
$routes->post('game/buyKey', 'Game::buyKey');

// Хранилище
$routes->get('game/storage', 'Game::storage');
$routes->post('game/moveItem', 'Game::moveItem');


// Банк
$routes->get('game/bank', 'Game::bank');
$routes->get('game/bankState', 'Game::bankState');
$routes->get('game/bankTransactions', 'Game::bankTransactions');
$routes->post('game/bank/deposit', 'Game::bankDeposit');
$routes->post('game/bank/withdraw', 'Game::bankWithdraw');
$routes->get('game/bankInvestmentHistory', 'Game::bankInvestmentHistory');
$routes->post('game/bank/invest', 'Game::bankInvest');
$routes->post('game/bank/invest/withdraw', 'Game::bankInvestWithdraw');
$routes->post('bank/invest', 'Game::bankInvest');
$routes->post('bank/invest/withdraw', 'Game::bankInvestWithdraw');
$routes->post('bank/invest/settings', 'Game::bankInvestSettings');
$routes->post('game/bank/invest/settings', 'Game::bankInvestSettings');

// Локации
$routes->get('locations', 'Game::locations');
$routes->post('locations/travel', 'Game::travelLocation');

// Добыча руды из модального окна прогулки
$routes->post('mining/mine', 'MiningController::mine');
$routes->post('mining/mine-all', 'MiningController::mineAll');

// Плавильня
$routes->get('craft', 'CraftController::index');
$routes->get('craft/state', 'CraftController::state');
$routes->post('craft/start', 'CraftController::start');
$routes->post('craft/claim', 'CraftController::claim');
$routes->post('craft/claim-reward', 'CraftController::claimReward');

// Рынок игроков
$routes->get('market', 'MarketController::index');
$routes->get('market/listings', 'MarketController::listings');
$routes->get('market/listingsData', 'MarketController::listingsDataJson');
$routes->get('market/my-listings', 'MarketController::myListings');
$routes->get('market/myListingsData', 'MarketController::myListingsData');
$routes->get('market/history', 'MarketController::history');
$routes->get('market/historyData', 'MarketController::historyData');
$routes->post('market/list', 'MarketController::list');
$routes->post('market/buy', 'MarketController::buy');
$routes->post('market/cancel', 'MarketController::cancel');
$routes->post('market/cancel-bulk', 'MarketController::cancelBulk');

// Колекции (предметы, фоны, аватары) + наградные сундуки прогресса
$routes->get('collections', 'CollectionController::index');
$routes->get('collections/data', 'CollectionController::data');
$routes->get('collections/(:num)', 'CollectionController::index/$1');
$routes->post('collections/claim-chest', 'CollectionController::claimChest');

// === АДМИН-ПАНЕЛЬ ALPHA (изолированный модуль по /admin) ===
// Публичная часть игры не содержит ни одной ссылки на /admin.
// Все роуты прогоняются через фильтр AdminAuthFilter (404 для посторонних).
$routes->get('admin/login', 'AdminController::login', ['filter' => 'adminAuth']);
$routes->post('admin/login', 'AdminController::loginPost', ['filter' => 'adminAuth']);
$routes->get('admin', 'AdminController::index', ['filter' => 'adminAuth']);
$routes->get('admin/dashboard', 'AdminController::index', ['filter' => 'adminAuth']);
$routes->get('admin/settings', 'AdminController::settings', ['filter' => 'adminAuth']);
$routes->post('admin/settings/save', 'AdminController::settingsSave', ['filter' => 'adminAuth']);
$routes->get('admin/staff', 'AdminController::staff', ['filter' => 'adminAuth']);
$routes->post('admin/staff/save', 'AdminController::staffSave', ['filter' => 'adminAuth']);
$routes->post('admin/staff/regenerate/(:num)', 'AdminController::staffRegenerate/$1', ['filter' => 'adminAuth']);
$routes->post('admin/staff/revoke/(:num)', 'AdminController::staffRevoke/$1', ['filter' => 'adminAuth']);
$routes->get('admin/audit', 'AdminController::audit', ['filter' => 'adminAuth']);

// Инспекция предмета + блокировка предмета в инвентаре
$routes->get('item/inspect/(:num)', 'MarketController::inspect/$1');
$routes->get('item/stats/(:num)', 'MarketController::stats/$1');
$routes->get('item/priceStats/(:num)', 'MarketController::priceStats/$1');
$routes->post('inventory/toggle-lock', 'Game::toggleLock');

// Игровой чат (виджет в layouts/main.php): поллинг, отправка, предметы игрока
$routes->get('chat/messages', 'ChatController::messages');
$routes->post('chat/send', 'ChatController::send');
$routes->get('chat/my-items', 'ChatController::myItems');
$routes->get('chat/item/(:num)', 'ChatController::itemCard/$1');
$routes->get('chat/player/(:num)', 'ChatController::playerCard/$1');
$routes->post('chat/report', 'ChatController::report');
$routes->post('chat/message/(:num)/delete', 'ChatController::deleteMessage/$1');
