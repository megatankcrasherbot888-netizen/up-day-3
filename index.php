<?php 
// Класс одной задачи: хранит её данные и умеет переводить себя в массив и обратно 
class Task { 
    public $id; 
    public $title; 
    public $done = false; 
    public $priority = 'normal'; // 'normal' (обычный) или 'high' (важный) 
    public $createdAt; 
 
    public function __construct($id, $title, $priority = 'normal', $createdAt = null) { 
        $this->id = $id; 
        $this->title = $title; 
        $this->priority = ($priority === 'high') ? 'high' : 'normal'; 
        // Если дата не передана (новая задача), ставим текущую дату и время 
        $this->createdAt = $createdAt ?? date("d.m.Y H:i"); 
    } 
 
    // Переключает статус задачи на противоположный (true <-> false) 
    public function toggle() { 
        $this->done = !$this->done; 
    } 
 
    // Сериализация: превращаем объект в обычный массив, чтобы записать его в JSON 
    public function toArray() { 
        return [ 
            "id" => $this->id, 
            "title" => $this->title, 
            "done" => $this->done, 
            "priority" => $this->priority, 
            "createdAt" => $this->createdAt, 
        ]; 
    } 
 
    // Статический метод-фабрика: собирает объект Task обратно из массива после 
чтения JSON 
    public static function fromArray($a) { 
        $task = new Task( 
            $a["id"], 
            $a["title"], 
            $a["priority"] ?? "normal", 
            $a["createdAt"] ?? date("d.m.Y H:i") 
        ); 
        $task->done = (bool)($a["done"] ?? false); 
        return $task; 
    } 
} 
 
// Класс-менеджер списка задач: прячет массив $tasks (инкапсуляция) и отвечает за 
файл tasks.json 
class TaskList { 
    private $tasks = []; 
    private $file = "tasks.json"; 
 
    // Типизация (Task $t) не позволяет добавить в список ничего, кроме объекта Task 
    public function add(Task $t) { 
        $this->tasks[] = $t; 
    } 
 
    public function all() { 
        return $this->tasks; 
    } 
 
    // Вычисляет следующий уникальный ID: берёт максимальный существующий и 
прибавляет 1 
    public function nextId() { 
        $max = 0; 
        foreach ($this->tasks as $t) { 
            if ($t->id > $max) $max = $t->id; 
        } 
        return $max + 1; 
    } 
 
    // Ищет задачу по ID; если не найдена — возвращает null 
    public function find($id) { 
        foreach ($this->tasks as $t) { 
            if ($t->id === $id) return $t; 
        } 
        return null; 
    } 
 
    // Удаляет задачу: array_filter оставляет все, кроме удаляемой, а array_values чинит 
индексы 
    public function remove($id) { 
        $this->tasks = array_values(array_filter( 
            $this->tasks, 
            fn($t) => $t->id !== $id 
        )); 
    } 
 
    // Считает количество выполненных задач для блока статистики 
    public function countDone() { 
        $count = 0; 
        foreach ($this->tasks as $t) { 
            if ($t->done) $count++; 
        } 
        return $count; 
    } 
 
    // Фильтрация по режиму: active (невыполненные), done (выполненные) или all (все) 
    public function filter($mode) { 
        $result = $this->tasks; 
        if ($mode === 'active') { 
            $result = array_values(array_filter($result, fn($t) => !$t->done)); 
        } elseif ($mode === 'done') { 
            $result = array_values(array_filter($result, fn($t) => $t->done)); 
        } 
 
        // Сортировка через usort: 0 = важная активная, 1 = обычная активная, 2 = 
выполненная 
        usort($result, function (Task $a, Task $b) { 
            $rankA = $a->done ? 2 : ($a->priority === 'high' ? 0 : 1); 
            $rankB = $b->done ? 2 : ($b->priority === 'high' ? 0 : 1); 
            if ($rankA !== $rankB) { 
                return $rankA <=> $rankB; 
            } 
            return $a->id <=> $b->id; 
        }); 
 
        return $result; 
    } 
 
    // Сохраняет все задачи в JSON-файл (JSON_UNESCAPED_UNICODE сохраняет 
кириллицу читаемой) 
    public function save() { 
        $data = []; 
        foreach ($this->tasks as $t) { 
            $data[] = $t->toArray(); 
        } 
        file_put_contents( 
            $this->file, 
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) 
        ); 
    } 
 
    // Загружает задачи из файла; если файла ещё нет — просто оставляет список 
пустым 
    public function load() { 
        if (!file_exists($this->file)) return; 
        $data = json_decode(file_get_contents($this->file), true); 
        foreach ($data ?? [] as $a) { 
            $this->tasks[] = Task::fromArray($a); 
        } 
    } 
} 
 
// === КОНТРОЛЛЕР: обрабатываем действия пользователя до вывода HTML === 
$list = new TaskList(); 
$list->load(); 
 
// Текущий выбранный фильтр из адресной строки (?filter=all|active|done) 
$filterMode = $_GET["filter"] ?? "all"; 
if (!in_array($filterMode, ["all", "active", "done"], true)) { 
    $filterMode = "all"; 
} 
$redirectUrl = ($filterMode === "all") ? "index.php" : "index.php?filter=" . $filterMode; 
 
// 1. Добавление новой задачи через POST-форму 
if (isset($_POST["title"]) && trim($_POST["title"]) !== "") { 
    $priority = $_POST["priority"] ?? "normal"; 
    $list->add(new Task($list->nextId(), trim($_POST["title"]), $priority)); 
    $list->save(); 
    // Приём POST-Redirect-GET: перезагружаем страницу, чтобы при нажатии F5 задача 
не продублировалась 
    header("Location: " . $redirectUrl); 
    exit; 
} 
 
// 2. Переключение статуса задачи по ссылке ?toggle=ID 
if (isset($_GET["toggle"])) { 
    $task = $list->find((int)$_GET["toggle"]); 
    if ($task) { 
        $task->toggle(); 
        $list->save(); 
    } 
    header("Location: " . $redirectUrl); 
    exit; 
} 
 
// 3. Удаление задачи по ссылке ?delete=ID 
if (isset($_GET["delete"])) { 
    $list->remove((int)$_GET["delete"]); 
    $list->save(); 
    header("Location: " . $redirectUrl); 
    exit; 
} 
 
// Подготавливаем статистику и отфильтрованный/отсортированный список для вывода 
$totalCount = count($list->all()); 
$doneCount = $list->countDone(); 
$leftCount = $totalCount - $doneCount; 
$visibleTasks = $list->filter($filterMode); 
?> 
<!DOCTYPE html> 
<html lang="ru"> 
<head> 
    <meta charset="UTF-8"> 
    <title>Мой список задач</title> 
    <style> 
        body { font-family: sans-serif; max-width: 640px; margin: 30px auto; } 
        .done { text-decoration: line-through; color: gray; } 
        .meta { display: block; font-size: 12px; color: #777; margin-top: 2px; } 
        .stats { background: #f3f4f6; padding: 8px 12px; border-radius: 6px; margin-bottom: 
12px; } 
        .filters { margin: 12px 0; } 
        .filters a.active-link { font-weight: bold; text-decoration: underline; } 
        li { margin: 10px 0; } 
        a { color: #047857; text-decoration: none; margin-left: 8px; } 
    </style> 
</head> 
<body> 
    <h1>Мой список задач</h1> 
 
    <!-- Статистика по задачам --> 
    <div class="stats"> 
        Всего задач: <b><?= $totalCount ?></b>, 
        выполнено: <b><?= $doneCount ?></b>, 
        осталось: <b><?= $leftCount ?></b> 
    </div> 
 
    <!-- Форма добавления задачи с выбором приоритета --> 
    <form method="post"> 
        <input type="text" name="title" placeholder="Новая задача..." required> 
        <select name="priority"> 
            <option value="normal">Обычный</option> 
            <option value="high">Важный</option> 
        </select> 
        <button type="submit">Добавить</button> 
    </form> 
 
    <!-- Ссылки-фильтры --> 
    <div class="filters"> 
        Показать: 
        <a href="?filter=all" class="<?= $filterMode === 'all' ? 'active-link' : '' ?>">Все</a> 
        <a href="?filter=active" class="<?= $filterMode === 'active' ? 'active-link' : '' 
?>">Активные</a> 
        <a href="?filter=done" class="<?= $filterMode === 'done' ? 'active-link' : '' 
?>">Выполненные</a> 
    </div> 
 
    <ul> 
        <?php foreach ($visibleTasks as $t): ?> 
            <li class="<?= $t->done ? 'done' : '' ?>"> 
                <!-- Важные задачи помечаем значком перед текстом --> 
                <?= $t->priority === 'high' ? '
⭐
 ' : '' ?> 
                <!-- htmlspecialchars защищает от вставки вредоносного HTML/JS --> 
                <?= htmlspecialchars($t->title) ?> 
                <a href="?toggle=<?= $t->id ?>&filter=<?= $filterMode ?>">✔</a> 
                <a href="?delete=<?= $t->id ?>&filter=<?= $filterMode ?>">✖</a> 
                <span class="meta">Создано: <?= htmlspecialchars($t->createdAt) ?></span> 
            </li> 
        <?php endforeach; ?> 
    </ul> 
 
    <?php if (count($visibleTasks) === 0): ?> 
        <p>Задач в этом списке пока нет.</p> 
    <?php endif; ?> 
</body> 
</html> 