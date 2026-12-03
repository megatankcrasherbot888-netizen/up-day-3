<?php 
// Трейт: добавляет дату создания и в Post, и в Comment (они не связаны 
наследованием) 
trait Timestampable { 
public $createdAt; 
public function initTimestamp() { 
$this->createdAt = date("d.m.Y H:i"); 
} 
} 
// Интерфейс-контракт: всё, что выводится на странице, обязано иметь метод render() 
interface Renderable { 
    public function render(); 
} 
// Базовый пользователь: если имя пустое, автоматически подставляется «Гость» 
class User { 
    public $name; 
 
    public function __construct($name) { 
        $this->name = trim($name) !== "" ? trim($name) : "Гость"; 
    } 
 
    public function getRole() { 
        return "Автор"; 
    } 
 
    public function canDelete() { 
        return false; 
    } 
} 
 
// Администратор наследует User, но переопределяет роль и получает право удалять 
посты 
class Admin extends User { 
    public function getRole() { 
        return "Администратор"; 
    } 
 
    public function canDelete() { 
        return true; 
    } 
} 
 
// Комментарий: подключает трейт даты и реализует Renderable 
class Comment implements Renderable { 
    use Timestampable; 
 
    public $author; 
    public $text; 
 
    public function __construct($author, $text) { 
        $this->author = $author; 
        $this->text = $text; 
        $this->initTimestamp(); 
    } 
 
    public function render() { 
        $a = htmlspecialchars($this->author); 
        // nl2br превращает переносы строк в <br>, htmlspecialchars защищает от XSS 
        $t = nl2br(htmlspecialchars($this->text)); 
        return "<div class='comment'><b>{$a}</b> 
<small>({$this->createdAt})</small><br>{$t}</div>"; 
    } 
} 
 
// Пост: использует композицию (внутри хранит массив объектов Comment), трейт даты 
и счётчик лайков 
class Post implements Renderable { 
    use Timestampable; 
 
    public $id; 
    public $author; 
    public $title; 
    public $text; 
    public $likes = 0; 
    private $comments = []; 
 
    public function __construct($id, $author, $title, $text, $likes = 0) { 
        $this->id = $id; 
        $this->author = $author; 
        $this->title = $title; 
        $this->text = $text; 
        $this->likes = (int)$likes; 
        $this->initTimestamp(); 
    } 
 
    public function like() { 
        $this->likes++; 
    } 
 
    public function addComment(Comment $c) { 
        $this->comments[] = $c; 
    } 
 
    public function getComments() { 
        return $this->comments; 
    } 
 
    public function commentsCount() { 
        return count($this->comments); 
    } 
 
    // $full = false -> режим анонса (первые 120 символов + «Читать далее»); $full = true -> полный пост 
    public function render($full = false, $roleParam = "") { 
        $t = htmlspecialchars($this->title); 
        $a = htmlspecialchars($this->author); 
        $postUrl = "?post={$this->id}{$roleParam}"; 
 
        $html = "<div class='post'>"; 
        if ($full) { 
            $html .= "<h2>{$t}</h2>"; 
            $body = nl2br(htmlspecialchars($this->text)); 
        } else { 
            // Заголовок в общем списке ведёт на страницу поста 
            $html .= "<h2><a href='{$postUrl}'>{$t}</a></h2>"; 
            // Вырезаем анонс в 120 символов с поддержкой русских букв (mb_substr) 
            $preview = mb_substr($this->text, 0, 120, 'UTF-8'); 
            if (mb_strlen($this->text, 'UTF-8') > 120) { 
                $preview .= "..."; 
            } 
            $body = nl2br(htmlspecialchars($preview)) 
                  . " <a href='{$postUrl}'>Читать далее →</a>"; 
        } 
 
        $html .= "<small>{$a} • {$this->createdAt} • комментариев: 
{$this->commentsCount()}</small>"; 
        $html .= "<p>{$body}</p>"; 
 
        // Кнопка лайка (сохраняет роль и открытый пост, если мы на странице одного 
поста) 
        $likeUrl = "?like={$this->id}{$roleParam}" . ($full ? "&post={$this->id}" : ""); 
        $html .= "<a class='like-btn' href='{$likeUrl}'>
❤
 {$this->likes}</a>"; 
        $html .= "</div>"; 
 
        return $html; 
    } 
} 
 
// Класс-коллекция всех постов: добавление, поиск, удаление и сохранение в blog.json 
class Blog { 
    private $posts = []; 
    private $file = "blog.json"; 
 
    // array_unshift кладёт новый пост в начало массива, чтобы свежие были сверху 
    public function addPost(Post $p) { 
        array_unshift($this->posts, $p); 
    } 
 
    public function all() { 
        return $this->posts; 
    } 
 
    public function nextId() { 
        $max = 0; 
        foreach ($this->posts as $p) { 
            if ($p->id > $max) $max = $p->id; 
        } 
        return $max + 1; 
    } 
 
    public function findPost($id) { 
        foreach ($this->posts as $p) { 
            if ($p->id === $id) return $p; 
        } 
        return null; 
    } 
 
    public function removePost($id) { 
        $this->posts = array_values(array_filter( 
            $this->posts, 
            fn($p) => $p->id !== $id 
        )); 
    } 
 
    // Сохраняем вложенную структуру: блог -> посты (с лайками) -> комментарии 
    public function save() { 
        $data = []; 
        foreach ($this->posts as $p) { 
            $comments = []; 
            foreach ($p->getComments() as $c) { 
                $comments[] = [ 
                    "author" => $c->author, 
                    "text" => $c->text, 
                    "createdAt" => $c->createdAt, 
                ]; 
            } 
            $data[] = [ 
                "id" => $p->id, 
                "author" => $p->author, 
                "title" => $p->title, 
                "text" => $p->text, 
                "likes" => $p->likes, 
                "createdAt" => $p->createdAt, 
                "comments" => $comments, 
            ]; 
        } 
        file_put_contents( 
            $this->file, 
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) 
        ); 
    } 
 
    // Загружаем посты и комментарии; даты перезаписываем сохранёнными после 
конструктора 
    public function load() { 
        if (!file_exists($this->file)) return; 
        $data = json_decode(file_get_contents($this->file), true); 
        foreach ($data ?? [] as $a) { 
            $p = new Post($a["id"], $a["author"], $a["title"], $a["text"], $a["likes"] ?? 0); 
            $p->createdAt = $a["createdAt"]; 
            foreach ($a["comments"] ?? [] as $ca) { 
                $c = new Comment($ca["author"], $ca["text"]); 
                $c->createdAt = $ca["createdAt"]; 
                $p->addComment($c); 
            } 
            $this->posts[] = $p; 
        } 
    } 
} 
 
// === КОНТРОЛЛЕР === 
$blog = new Blog(); 
$blog->load(); 
 
// Определяем роль из адресной строки (?role=admin) 
$isAdmin = ($_GET["role"] ?? "") === "admin"; 
$user = $isAdmin ? new Admin("Админ") : new User("Автор"); 
$roleParam = $isAdmin ? "&role=admin" : ""; 
$baseUrl = $isAdmin ? "index.php?role=admin" : "index.php"; 
 
// Проверяем, открыта ли страница конкретного поста (?post=ID) 
$singlePostId = isset($_GET["post"]) ? (int)$_GET["post"] : null; 
 
// 1. Добавление нового поста (имя берём из формы через конструктор User: пустое 
станет «Гость») 
if (isset($_POST["title"], $_POST["text"])) { 
    if (trim($_POST["title"]) !== "" && trim($_POST["text"]) !== "") { 
        $authorObj = new User($_POST["name"] ?? ""); 
        $blog->addPost(new Post( 
            $blog->nextId(), 
            $authorObj->name, 
            trim($_POST["title"]), 
            trim($_POST["text"]) 
        )); 
        $blog->save(); 
    } 
    header("Location: " . $baseUrl); 
    exit; 
} 
 
// 2. Добавление комментария к конкретному посту (по скрытому полю post_id) 
if (isset($_POST["comment_text"], $_POST["post_id"])) { 
    $postId = (int)$_POST["post_id"]; 
    $post = $blog->findPost($postId); 
    if ($post && trim($_POST["comment_text"]) !== "") { 
        $commentAuthor = new User($_POST["name"] ?? ""); 
        $post->addComment(new Comment($commentAuthor->name, 
trim($_POST["comment_text"]))); 
        $blog->save(); 
    } 
    $target = $singlePostId ? "index.php?post={$singlePostId}{$roleParam}" : $baseUrl; 
    header("Location: " . $target); 
    exit; 
} 
 
// 3. Лайк поста (?like=ID) 
if (isset($_GET["like"])) { 
    $post = $blog->findPost((int)$_GET["like"]); 
    if ($post) { 
        $post->like(); 
        $blog->save(); 
    } 
    $target = $singlePostId ? "index.php?post={$singlePostId}{$roleParam}" : $baseUrl; 
    header("Location: " . $target); 
    exit; 
} 
 
// 4. Удаление поста: серверная проверка $user->canDelete() защищает от ручного 
ввода ?delete=ID 
if (isset($_GET["delete"]) && $user->canDelete()) { 
    $blog->removePost((int)$_GET["delete"]); 
    $blog->save(); 
    header("Location: index.php?role=admin"); 
    exit; 
} 
 
// Если передан ?post=ID — показываем только один пост; иначе весь список 
$singlePost = $singlePostId ? $blog->findPost($singlePostId) : null; 
$postsToShow = $singlePost ? [$singlePost] : $blog->all(); 
?> 
<!DOCTYPE html> 
<html lang="ru"> 
<head> 
    <meta charset="UTF-8"> 
    <title>Мини-блог</title> 
    <style> 
        body { font-family: sans-serif; max-width: 720px; margin: 30px auto; } 
        .post { border: 1px solid #ddd; border-radius: 10px; padding: 12px 18px; margin-top: 
16px; } 
        .post h2 a { color: #111; text-decoration: none; } 
        .post h2 a:hover { text-decoration: underline; } 
        .comment { background: #f6f0e7; border-radius: 8px; padding: 8px 12px; margin: 6px 0 
6px 20px; } 
        form { background: #fbeee0; padding: 12px; border-radius: 8px; margin: 12px 0; } 
        textarea, input[type=text] { width: 95%; margin: 4px 0; padding: 6px; } 
        .like-btn { display: inline-block; text-decoration: none; color: #b91c1c; font-weight: bold; 
} 
        .delete-link { color: #dc2626; margin-left: 12px; font-size: 14px; } 
    </style> 
</head> 
<body> 
    <h1>Мини-блог</h1> 
 
    <p> 
        Вы вошли как: <b><?= htmlspecialchars($user->name) ?></b> (<?= $user->getRole() 
?>) 
        | <a href="?role=admin<?= $singlePost ? '&post=' . $singlePost->id : '' ?>">войти как 
админ</a> 
        | <a href="<?= $singlePost ? '?post=' . $singlePost->id : 'index.php' ?>">войти как 
автор</a> 
    </p> 
 
    <?php if ($singlePost): ?> 
        <p><a href="<?= $baseUrl ?>">← Назад ко всем постам</a></p> 
    <?php else: ?> 
        <!-- Форма публикации нового поста (скрывается на странице отдельного поста) --> 
        <form method="post"> 
            <b>Новый пост</b><br> 
            <input type="text" name="name" placeholder="Ваше имя (необязательно)"><br> 
            <input type="text" name="title" placeholder="Заголовок" required><br> 
            <textarea name="text" rows="3" placeholder="Текст поста" 
required></textarea><br> 
            <button>Опубликовать</button> 
        </form> 
    <?php endif; ?> 
 
    <?php if ($singlePostId && !$singlePost): ?> 
        <p>Пост не найден. <a href="<?= $baseUrl ?>">Вернуться к списку</a></p> 
    <?php endif; ?> 
 
    <?php foreach ($postsToShow as $post): ?> 
        <!-- В режиме одного поста передаём $full = true, в списке — $full = false (анонс) --> 
        <?= $post->render((bool)$singlePost, $roleParam) ?> 
 
        <?php if ($user->canDelete()): ?> 
            <p><a class="delete-link" href="?role=admin&delete=<?= $post->id ?>">
🗑
 Удалить 
пост</a></p> 
        <?php endif; ?> 
 
        <!-- Вложенный цикл вывода комментариев к этому посту --> 
        <?php foreach ($post->getComments() as $c): ?> 
            <?= $c->render() ?> 
        <?php endforeach; ?> 
 
        <!-- Форма добавления комментария: скрытое поле post_id привязывает его к 
нужному посту --> 
        <form method="post"> 
            <input type="hidden" name="post_id" value="<?= $post->id ?>"> 
            <input type="text" name="name" placeholder="Ваше имя (необязательно)"><br> 
            <input type="text" name="comment_text" placeholder="Ваш комментарий..." 
required><br> 
            <button>Отправить</button> 
        </form> 
    <?php endforeach; ?> 
</body> 
</html> 