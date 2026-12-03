<?php 
// Интерфейс-контракт: любой объект в библиотеке обязан уметь рисовать свою 
HTML-карточку 
interface Renderable { 
    public function render(); 
} 
 
// Абстрактный класс-предок: объект MediaItem создать нельзя, он хранит общие поля 
и методы всех изданий 
abstract class MediaItem { 
    public $title; 
    public $year; 
    public $isBorrowed = false; // статус выдачи издания («на руках») 
 
    public function __construct($title, $year, $isBorrowed = false) { 
        $this->title = $title; 
        $this->year = (int)$year; 
        $this->isBorrowed = (bool)$isBorrowed; 
    } 
 
    // Абстрактный метод: каждый класс-потомок обязан вернуть своё название типа 
    abstract public function getType(); 
 
    // Переключает статус «выдано / в наличии» 
    public function toggleBorrow() { 
        $this->isBorrowed = !$this->isBorrowed; 
    } 
 
    // Общий поиск по названию без учёта регистра (mb_stripos корректно работает с 
кириллицей) 
    public function matches($query) { 
        return $query === "" || mb_stripos($this->title, $query) !== false; 
    } 
 
    // Общий расчёт возраста издания для всех потомков 
    public function getAge() { 
        return (int)date("Y") - $this->year; 
    } 
 
    // Вспомогательный метод для сборки кнопки «Выдать / Вернуть» и пометки статуса 
на карточке 
    protected function renderBorrowFooter($index, $extraQuery) { 
        $statusHtml = $this->isBorrowed ? " <span class='badge'>на руках</span>" : ""; 
        $linkText = $this->isBorrowed ? "Вернуть" : "Выдать"; 
        $linkHtml = ($index !== null) 
            ? " | <a href='?borrow={$index}{$extraQuery}'>{$linkText}</a>" 
            : ""; 
        return "<small>Возраст издания: {$this->getAge()} 
лет{$statusHtml}{$linkHtml}</small>"; 
    } 
} 
 
// Наследник 1: Книга (добавляет поле $author и расширяет поиск по автору) 
class Book extends MediaItem implements Renderable { 
    public $author; 
 
    public function __construct($title, $year, $author, $isBorrowed = false) { 
        parent::__construct($title, $year, $isBorrowed); // вызываем конструктор родителя 
        $this->author = $author; 
    } 
 
    public function getType() { 
        return "Книга"; 
    } 
 
    // Расширяем родительский поиск: ищем и в названии (через parent::matches), и в 
авторе 
    public function matches($query) { 
        return parent::matches($query) || mb_stripos($this->author, $query) !== false; 
    } 
 
    public function render($index = null, $extraQuery = "") { 
        $t = htmlspecialchars($this->title); 
        $a = htmlspecialchars($this->author); 
        $cls = $this->isBorrowed ? "card-item borrowed" : "card-item"; 
        return "<div class='{$cls}'><b>
📖
 {$t}</b><br>" 
             . "{$this->getType()} • {$a} • {$this->year} г.<br>" 
             . $this->renderBorrowFooter($index, $extraQuery) . "</div>"; 
    } 
} 
 
// Наследник 2: Журнал (добавляет номер выпуска $number) 
class Magazine extends MediaItem implements Renderable { 
    public $number; 
 
    public function __construct($title, $year, $number, $isBorrowed = false) { 
        parent::__construct($title, $year, $isBorrowed); 
        $this->number = (int)$number; 
    } 
 
    public function getType() { 
        return "Журнал"; 
    } 
 
    public function render($index = null, $extraQuery = "") { 
        $t = htmlspecialchars($this->title); 
        $cls = $this->isBorrowed ? "card-item borrowed" : "card-item"; 
        return "<div class='{$cls}'><b>
📰
 {$t}</b><br>" 
             . "{$this->getType()} • №{$this->number} • {$this->year} г.<br>" 
             . $this->renderBorrowFooter($index, $extraQuery) . "</div>"; 
    } 
} 
 
// Наследник 3 (самостоятельная работа): DVD-диск (добавляет длительность в 
минутах) 
class Dvd extends MediaItem implements Renderable { 
    public $duration; 
 
    public function __construct($title, $year, $duration, $isBorrowed = false) { 
        parent::__construct($title, $year, $isBorrowed); 
        $this->duration = (int)$duration; 
    } 
 
    public function getType() { 
        return "DVD"; 
    } 
 
    public function render($index = null, $extraQuery = "") { 
        $t = htmlspecialchars($this->title); 
        $cls = $this->isBorrowed ? "card-item borrowed" : "card-item"; 
        return "<div class='{$cls}'><b>
📀
 {$t}</b><br>" 
             . "{$this->getType()} • {$this->duration} мин. • {$this->year} г.<br>" 
             . $this->renderBorrowFooter($index, $extraQuery) . "</div>"; 
    } 
} 
 
// Класс-каталог: хранит все издания, ищет, сортирует, считает статистику и сохраняет в 
JSON 
class Library { 
    private $items = []; 
    private $file = "library.json"; 
 
    // Принимает любой объект-наследник MediaItem (книгу, журнал, DVD) 
    public function add(MediaItem $item) { 
        $this->items[] = $item; 
    } 
 
    // Переключает статус выдачи по порядковому индексу в массиве 
    public function toggleBorrowAt($index) { 
        if (isset($this->items[$index])) { 
            $this->items[$index]->toggleBorrow(); 
            return true; 
        } 
        return false; 
    } 
 
    // Поиск: сохраняет исходные ключи массива ($index), чтобы ссылка ?borrow=N 
указывала на верный элемент 
    public function search($query) { 
        $result = []; 
        foreach ($this->items as $index => $item) { 
            if ($item->matches(trim($query))) { 
                $result[$index] = $item; 
            } 
        } 
        return $result; 
    } 
 
    // Сортировка всего каталога по году издания с помощью usort 
    public function sortByYear() { 
        usort($this->items, fn(MediaItem $a, MediaItem $b) => $a->year <=> $b->year); 
    } 
 
    // Подсчёт статистики по типам изданий с помощью оператора instanceof 
    public function stats() { 
        $stats = ["books" => 0, "magazines" => 0, "dvds" => 0]; 
        foreach ($this->items as $item) { 
            if ($item instanceof Book) { 
                $stats["books"]++; 
            } elseif ($item instanceof Magazine) { 
                $stats["magazines"]++; 
            } elseif ($item instanceof Dvd) { 
                $stats["dvds"]++; 
            } 
        } 
        return $stats; 
    } 
 
    public function count() { 
        return count($this->items); 
    } 
 
    public function save() { 
        $data = []; 
        foreach ($this->items as $item) { 
            $data[] = $this->itemToArray($item); 
        } 
        file_put_contents( 
            $this->file, 
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) 
        ); 
    } 
 
    // При загрузке по полю "type" понимаем, объект какого именно класса создать 
    public function load() { 
        if (!file_exists($this->file)) return; 
        $data = json_decode(file_get_contents($this->file), true); 
        foreach ($data ?? [] as $a) { 
            $borrowed = (bool)($a["isBorrowed"] ?? false); 
            if ($a["type"] === "book") { 
                $this->items[] = new Book($a["title"], $a["year"], $a["author"] ?? "", $borrowed); 
            } elseif ($a["type"] === "magazine") { 
                $this->items[] = new Magazine($a["title"], $a["year"], $a["number"] ?? 1, 
$borrowed); 
            } elseif ($a["type"] === "dvd") { 
                $this->items[] = new Dvd($a["title"], $a["year"], $a["duration"] ?? 0, $borrowed); 
            } 
        } 
    } 
 
    // Превращает объект в массив и добавляет метку "type" для будущего 
восстановления 
    private function itemToArray(MediaItem $item) { 
        if ($item instanceof Book) { 
            return [ 
                "type" => "book", 
                "title" => $item->title, 
                "year" => $item->year, 
                "author" => $item->author, 
                "isBorrowed" => $item->isBorrowed, 
            ]; 
        } 
        if ($item instanceof Dvd) { 
            return [ 
                "type" => "dvd", 
                "title" => $item->title, 
                "year" => $item->year, 
                "duration" => $item->duration, 
                "isBorrowed" => $item->isBorrowed, 
            ]; 
        } 
        return [ 
            "type" => "magazine", 
            "title" => $item->title, 
            "year" => $item->year, 
            "number" => $item->number, 
            "isBorrowed" => $item->isBorrowed, 
        ]; 
    } 
} 
 
// === КОНТРОЛЛЕР === 
$lib = new Library(); 
$lib->load(); 
 
$query = $_GET["q"] ?? ""; 
$sortMode = $_GET["sort"] ?? ""; 
 
// Если включена сортировка по году — сортируем до обработки выдачи, чтобы 
индексы совпадали 
if ($sortMode === "year") { 
    $lib->sortByYear(); 
} 
 
// Собираем хвост GET-параметров, чтобы сохранять поиск и сортировку после 
действий 
$params = []; 
if ($query !== "") $params["q"] = $query; 
if ($sortMode === "year") $params["sort"] = "year"; 
$extraQuery = !empty($params) ? "&" . http_build_query($params) : ""; 
$redirectUrl = !empty($params) ? "index.php?" . http_build_query($params) : "index.php"; 
 
// Обработка добавления нового издания через POST 
if (isset($_POST["title"], $_POST["year"], $_POST["kind"])) { 
    $title = trim($_POST["title"]); 
    $year = (int)$_POST["year"]; 
    if ($title !== "" && $year > 1400 && $year <= (int)date("Y")) { 
        if ($_POST["kind"] === "book") { 
            $lib->add(new Book($title, $year, trim($_POST["author"] ?? ""))); 
        } elseif ($_POST["kind"] === "dvd") { 
            $lib->add(new Dvd($title, $year, (int)($_POST["duration"] ?? 0))); 
        } else { 
            $lib->add(new Magazine($title, $year, (int)($_POST["number"] ?? 1))); 
        } 
        $lib->save(); 
        header("Location: " . $redirectUrl); 
exit; 
    } 
} 
 
// Обработка выдачи/возврата издания по ссылке ?borrow=N 
if (isset($_GET["borrow"])) { 
    if ($lib->toggleBorrowAt((int)$_GET["borrow"])) { 
        $lib->save(); 
    } 
    header("Location: " . $redirectUrl); 
    exit; 
} 
 
$found = $lib->search($query); 
$stats = $lib->stats(); 
?> 
<!DOCTYPE html> 
<html lang="ru"> 
<head> 
    <meta charset="UTF-8"> 
    <title>Электронная библиотека</title> 
    <style> 
        body { font-family: sans-serif; max-width: 720px; margin: 30px auto; } 
        .card-item { border: 1px solid #ccc; border-radius: 8px; padding: 10px 14px; margin: 8px 
0; } 
        .card-item.borrowed { background: #e5e7eb; color: #555; } 
        .badge { background: #6b7280; color: #fff; padding: 1px 6px; border-radius: 4px; 
font-size: 11px; } 
        .stats { background: #f3f4f6; padding: 8px 12px; border-radius: 8px; margin-bottom: 
12px; } 
        form { margin: 14px 0; padding: 12px; background: #eef2fb; border-radius: 8px; } 
        input, select { margin: 4px 4px 4px 0; padding: 4px; } 
    </style> 
</head> 
<body> 
    <h1>Электронная библиотека</h1> 
 
    <!-- Статистика по типам изданий --> 
    <div class="stats"> 
        Книг: <b><?= $stats["books"] ?></b> | 
        Журналов: <b><?= $stats["magazines"] ?></b> | 
        DVD: <b><?= $stats["dvds"] ?></b> 
    </div> 
 
    <!-- Форма поиска (GET, чтобы ссылку на результат можно было сохранить) --> 
    <form method="get"> 
        <input type="text" name="q" placeholder="Поиск по названию или автору..." 
value="<?= htmlspecialchars($query) ?>"> 
        <?php if ($sortMode === "year"): ?> 
            <input type="hidden" name="sort" value="year"> 
        <?php endif; ?> 
        <button>Найти</button> 
        <?php if ($sortMode === "year"): ?> 
            <a href="<?= $query !== '' ? '?q=' . urlencode($query) : 'index.php' ?>">Сбросить 
сортировку</a> 
        <?php else: ?> 
            <a href="?sort=year<?= $query !== '' ? '&q=' . urlencode($query) : '' 
?>">Сортировать по году</a> 
        <?php endif; ?> 
    </form> 
 
    <!-- Форма добавления нового издания (POST) --> 
    <form method="post"> 
        <b>Добавить издание:</b><br> 
        <select name="kind"> 
            <option value="book">Книга</option> 
            <option value="magazine">Журнал</option> 
            <option value="dvd">DVD</option> 
        </select> 
        <input type="text" name="title" placeholder="Название" required> 
        <input type="number" name="year" placeholder="Год" required> 
        <input type="text" name="author" placeholder="Автор (для книги)"> 
        <input type="number" name="number" placeholder="Номер (для журнала)"> 
        <input type="number" name="duration" placeholder="Длительность, мин (для DVD)"> 
        <button>Добавить</button> 
    </form> 
 
    <p>Найдено изданий: <b><?= count($found) ?></b> (всего в библиотеке: <?= 
$lib->count() ?>)</p> 
 
    <!-- Полиморфизм: не проверяем тип объекта, каждый класс сам знает, как себя 
отрисовать --> 
    <?php foreach ($found as $index => $item): ?> 
        <?= $item->render($index, $extraQuery) ?> 
    <?php endforeach; ?> 
</body> 
</html> 