<?php
declare(strict_types=1);

/** Starter catalogue (included from base.php with $db in scope). Copies get sequential barcodes/accession numbers. */

use App\Services\CatalogService;

$catId = fn (string $code) => (int) $db->fetchColumn('SELECT id FROM categories WHERE code = :c', ['c' => $code]);
$ctId = fn (string $code) => (int) $db->fetchColumn('SELECT id FROM collection_types WHERE code = :c', ['c' => $code]);
$loc = (int) $db->fetchColumn("SELECT id FROM locations WHERE name = 'General Collection'");
$refLoc = (int) $db->fetchColumn("SELECT id FROM locations WHERE name = 'Reference Section'");
$filLoc = (int) $db->fetchColumn("SELECT id FROM locations WHERE name = 'Filipiniana Section'");

// isbn, title, subtitle, authors, publisher, year, edition, category, collection, pages, subjects, tags, copies, cost, description
$books = [
    ['9780262046305', 'Introduction to Algorithms', null, 'Thomas H. Cormen; Charles E. Leiserson; Ronald L. Rivest; Clifford Stein', 'MIT Press', 2022, '4th', 'CS', 'GEN', 1312, 'Algorithms; Data structures', 'programming, computer science', 3, '4500.00', 'Comprehensive textbook covering a broad range of algorithms in depth.'],
    ['9780132350884', 'Clean Code', 'A Handbook of Agile Software Craftsmanship', 'Robert C. Martin', 'Prentice Hall', 2008, '1st', 'CS', 'GEN', 464, 'Software engineering', 'programming, best practices', 2, '2800.00', 'Principles, patterns and practices of writing clean code.'],
    ['9780134685991', 'Effective Java', null, 'Joshua Bloch', 'Addison-Wesley', 2018, '3rd', 'CS', 'GEN', 412, 'Java (Computer program language)', 'programming, java', 2, '2600.00', 'Best practices for the Java platform.'],
    ['9781492056355', 'Fluent Python', 'Clear, Concise, and Effective Programming', 'Luciano Ramalho', "O'Reilly Media", 2022, '2nd', 'CS', 'GEN', 1012, 'Python (Computer program language)', 'programming, python', 1, '3200.00', 'A hands-on guide to writing effective, idiomatic Python code.'],
    ['9780073523323', 'Database System Concepts', null, 'Abraham Silberschatz; Henry F. Korth; S. Sudarshan', 'McGraw-Hill', 2019, '7th', 'CS', 'GEN', 1376, 'Database management', 'databases, sql', 2, '3900.00', 'Fundamental concepts of database management systems.'],
    ['9780393979503', 'Calculus', 'Early Transcendentals', 'James Stewart', 'Cengage Learning', 2015, '8th', '500', 'GEN', 1368, 'Calculus', 'mathematics', 3, '3500.00', 'Widely used calculus textbook.'],
    ['9780321856562', 'Campbell Biology', null, 'Lisa A. Urry; Michael L. Cain; Steven A. Wasserman', 'Pearson', 2016, '11th', '500', 'GEN', 1488, 'Biology', 'science', 2, '4200.00', 'Introductory biology for science majors.'],
    ['9780393356687', 'Sapiens', 'A Brief History of Humankind', 'Yuval Noah Harari', 'Harper', 2015, null, '900', 'GEN', 464, 'Civilization -- History', 'history, anthropology', 2, '950.00', 'A survey of the history of humankind.'],
    ['9780061120084', 'To Kill a Mockingbird', null, 'Harper Lee', 'Harper Perennial', 2006, null, '800', 'FIC', 336, 'Fiction', 'classic, novel', 2, '550.00', 'Pulitzer Prize-winning novel of race and justice in the American South.'],
    ['9780451524935', '1984', null, 'George Orwell', 'Signet Classics', 1961, null, '800', 'FIC', 328, 'Dystopias -- Fiction', 'classic, dystopia', 1, '400.00', 'Classic dystopian novel.'],
    ['9789712715297', 'Noli Me Tangere', null, 'José Rizal', 'Anvil Publishing', 2006, null, '800', 'FIL', 480, 'Philippine fiction', 'filipiniana, rizal', 3, '450.00', "José Rizal's novel exposing abuses during Spanish colonial rule."],
    ['9789712715303', 'El Filibusterismo', null, 'José Rizal', 'Anvil Publishing', 2006, null, '800', 'FIL', 400, 'Philippine fiction', 'filipiniana, rizal', 2, '450.00', 'Sequel to Noli Me Tangere.'],
    ['9789715420594', 'History of the Filipino People', null, 'Teodoro A. Agoncillo', 'Garotech Publishing', 1990, '8th', '900', 'FIL', 610, 'Philippines -- History', 'filipiniana, history', 2, '780.00', 'Standard reference on Philippine history.'],
    ['9780199571123', 'Oxford Dictionary of English', null, 'Angus Stevenson', 'Oxford University Press', 2010, '3rd', '400', 'REF', 2112, 'English language -- Dictionaries', 'reference, dictionary', 1, '5200.00', 'Comprehensive dictionary of current English.'],
    ['9781433832161', 'Publication Manual of the American Psychological Association', null, 'American Psychological Association', 'American Psychological Association', 2019, '7th', '000', 'RES', 428, 'Authorship -- Style manuals', 'research, citation', 2, '2100.00', 'Official APA style guide.'],
    ['9780134093413', 'Principles of Economics', null, 'Karl E. Case; Ray C. Fair; Sharon E. Oster', 'Pearson', 2017, '12th', '300', 'GEN', 816, 'Economics', 'economics, business', 2, '3100.00', 'Introductory economics textbook.'],
    ['9780743269513', 'The 7 Habits of Highly Effective People', null, 'Stephen R. Covey', 'Free Press', 2004, null, '100', 'GEN', 384, 'Success', 'self-help', 1, '650.00', 'Principles for personal and professional effectiveness.'],
    ['9781119293491', 'Engineering Mechanics', 'Statics', 'J. L. Meriam; L. G. Kraige', 'Wiley', 2016, '8th', '600', 'GEN', 528, 'Mechanics, Applied', 'engineering', 2, '3300.00', 'Statics for engineering students.'],
];

foreach ($books as [$isbn, $title, $sub, $authors, $pub, $year, $ed, $cat, $ct, $pages, $subjects, $tags, $copies, $cost, $desc]) {
    $bookId = CatalogService::saveBook([
        'isbn' => $isbn, 'title' => $title, 'subtitle' => $sub, 'publisher' => $pub, 'publication_year' => $year, 'edition' => $ed,
        'category_id' => $catId($cat), 'collection_type_id' => $ctId($ct), 'language' => $cat === 'FIL' && str_contains($title, 'History') ? 'English' : 'English',
        'call_number' => null, 'description' => $desc, 'pages' => $pages, 'acquisition_source' => 'purchase', 'authors' => $authors,
        'subjects' => $subjects, 'tags' => $tags, 'holds_allowed' => $ct === 'REF' ? 0 : 1,
    ]);
    CatalogService::addCopies($bookId, $copies, [
        'location_id' => $ct === 'REF' ? $refLoc : ($ct === 'FIL' ? $filLoc : $loc), 'shelf' => $cat . '-' . strtoupper(substr($title, 0, 1)),
        'acquisition_date' => date('Y-m-d', strtotime('-' . random_int(30, 700) . ' days')), 'acquisition_cost' => $cost,
        'condition' => 'good', 'notes' => '', 'source' => 'purchase',
    ]);
}
