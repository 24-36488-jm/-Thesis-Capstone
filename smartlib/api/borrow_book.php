<?php
require_once __DIR__ . '/db.php';

$in = getJsonInput();
$memberId = strtoupper(trim($in['memberId'] ?? ''));
$bookId = strtoupper(trim($in['bookId'] ?? ''));
$dueDate = trim($in['dueDate'] ?? '');
$borrowedAt = trim($in['borrowedAt'] ?? date('Y-m-d h:i A'));

$mStmt = $pdo->prepare('SELECT * FROM members WHERE UPPER(id) = ?');
$mStmt->execute([$memberId]);
$member = $mStmt->fetch();
if (!$member) {
    echo json_encode(['ok' => false, 'error' => "Member QR \"{$memberId}\" not found."]);
    exit;
}

$bStmt = $pdo->prepare('SELECT * FROM books WHERE UPPER(id) = ?');
$bStmt->execute([$bookId]);
$book = $bStmt->fetch();
if (!$book) {
    echo json_encode(['ok' => false, 'error' => "Book QR \"{$bookId}\" not found."]);
    exit;
}
if ($book['status'] !== 'Available') {
    echo json_encode(['ok' => false, 'error' => "\"{$book['title']}\" is currently {$book['status']}."]);
    exit;
}

$rules = $pdo->query('SELECT * FROM library_rules WHERE id = 1')->fetch();
$maxBooks = (int)($rules['max_books_per_member'] ?? 3);

$activeLoansStmt = $pdo->prepare('SELECT * FROM books WHERE borrower_id = ? AND status != "Available"');
$activeLoansStmt->execute([$member['id']]);
$activeLoans = $activeLoansStmt->fetchAll();

if (count($activeLoans) >= $maxBooks) {
    echo json_encode(['ok' => false, 'error' => "Borrowing limit reached ({$maxBooks} books max)."]);
    exit;
}

$updBook = $pdo->prepare('UPDATE books SET status = "Borrowed", borrower_id = ?, borrowed_at = ?, due_date = ?, borrow_count = borrow_count + 1 WHERE id = ?');
$updBook->execute([$member['id'], $borrowedAt, $dueDate, $book['id']]);

$txCount = (int)$pdo->query('SELECT COUNT(*) FROM transactions')->fetchColumn();
$txId = 'TX-' . (9000 + $txCount + 1);
$insTx = $pdo->prepare('INSERT INTO transactions (tx_id, member_id, book_id, borrowed_at, due_date, returned_at, notice_sent) VALUES (?, ?, ?, ?, ?, NULL, 0)');
$insTx->execute([$txId, $member['id'], $book['id'], $borrowedAt, $dueDate]);

echo json_encode(['ok' => true, 'txId' => $txId]);