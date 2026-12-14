<?php
// # TOMBSTONE GENERATOR
// This page writes the official label text for any Walters artwork. Give it
// the artwork's ID number, and it returns one line naming the artist, title,
// date, and source, formatted by the Marketing and Communications section of
// the museum's style guide and ready to paste into a caption, press release,
// or web page.
//
// Museum terms used here:
//
// Tombstone
// : the short block of facts printed beside an artwork on a gallery wall:
//   artist, title, date, credit line, and accession number.
//
// Accession number
// : the museum's unique ID for an object, such as 37.2629 or W.151.261V.
//
// Credit line
// : how the museum came to own the work, such as "Acquired by Henry Walters".
//
// Usage: open /tombstone/index.php?accessionNumber=37.2629 to get
//   William Mulready, Ira Aldridge in the Role of Shakespeare's "Othello",
//   ca. 1826. Gift of the Honorable Francis D. Murnaghan, Jr., 1987,
//   acc. no. 37.2629
//
// The facts come from the collections database behind art.thewalters.org.
// Most of the collection is represented in this database, though not all.
// The page reads it with a read-only login.


// ## Tombstone Text -----------------------------------------------------------
// Returns the tombstone as HTML for one artwork row from the database. When
// the artist is unknown, the place where the work was made stands in for the
// name. Blank fields drop out along with their commas. Every value is escaped,
// because titles and credit lines contain characters such as & and ".
function tombstone_html(array $row): string {
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE);
    $number = $e($row['number']);
    $creator = trim((string) $row['creator_search_string']);
    $place = trim((string) $row['place_of_origin']);
    // The style guide drops the date's parenthetical suffix, e.g. "(Edo)".
    $date = trim(preg_replace('/\s*\([^)]*\)/', '', (string) $row['date']));
    $credit = trim((string) $row['credit']);

    $parts = [];
    if ($creator !== '') {
        $parts[] = $e($creator);
    }
    $parts[] = "<a href='https://purl.thewalters.org/art/$number'><em id='title' style='font-style: italic;'>" . $e($row['title']) . "</em></a>";
    if ($creator === '' && $place !== '') {
        $parts[] = $e($place);
    }
    if ($date !== '') {
        $parts[] = $e($date);
    }

    $html = implode(', ', $parts) . '.';
    if ($credit !== '') {
        $html .= ' ' . $e($credit);
    }
    // With no credit line, the accession number starts its own sentence.
    $html .= "<span id='accNumOutput'>" . ($credit !== '' ? ', acc. no. ' : ' Acc. no. ') . $number . "</span>";
    return $html;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Walters Object Tombstone Generator</title>
    <style>
      * {font-family: -apple-system, BlinkMacSystemFont, avenir next, avenir, segoe ui, helvetica neue, helvetica, Cantarell, Ubuntu, roboto, noto, arial, sans-serif;}
      hgroup * {font-size: 125%;}
      form, #tombstone {margin-bottom:5em;}
        .italic-title {
            font-style: italic;
        }
    </style>
    <script>
        // Hides or shows the accession number, since some captions omit it.
        function toggleAccessionNumber() {
            var numberElement = document.getElementById('accNumOutput');
            if (numberElement.style.display === 'none') {
                numberElement.style.display = 'inline';
            } else {
                numberElement.style.display = 'none';
            }
        }

        // Turns the title's italics on or off, for pasting into places that
        // style titles their own way.
        function toggleItalics() {
            var titleElement = document.getElementById('title');
            if (titleElement) {
                var fontStyle = window.getComputedStyle(titleElement).fontStyle;
                titleElement.style.fontStyle = fontStyle === 'italic' ? 'normal' : 'italic';
            }
        }
    </script>
</head>
<body>

    <hgroup>
      <h1>Tombstone Generator</h1>
      <p>This tool writes a "tombstone" credit line for online artworks from the Walters Art Museum. Since most artworks are online, it should be able to describe most any artwork from the collection. The output is formatted according to the Marketing and Communications section of the museum's style guide.</p>
    </hgroup>

    <form method="get" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'], ENT_QUOTES); ?>">
        <label for="accessionNumber">Accession Number:</label>
        <input type="text" name="accessionNumber" id="accessionNumber" required>
        <input type="submit" value="Search">
    </form>

    <?php


    // ## Look Up One Artwork --------------------------------------------------
    // Runs only after someone submits the form, which puts the accession
    // number in the URL.
    if (isset($_GET['accessionNumber'])) {

        // ### reject malformed input
        // Most accession numbers use only letters, digits, dots, and hyphens
        // (37.1940.123, W.151.261V), so this rejects anything else before it
        // reaches the database. A few carry a parenthetical, such as
        // "VO.1 (22.18, 22.19, 22.225)", and this pattern rejects those too.
        $accessionNumber = trim($_GET['accessionNumber']);
        if (!preg_match('/^[a-zA-Z0-9.-]+$/u', $accessionNumber)) {
            echo "<h2>Invalid Accession Number format.</h2>";
            exit;
        }

        // ### connect to the database
        // The login lives in .env outside the repo, because the repo is
        // public. A missing .env is logged, and visitors see only a short
        // notice. A failed connection throws a mysqli exception (the PHP 8.1+
        // default), which the server logs and, with display_errors off, keeps
        // off the page.
        $envFile = dirname(__DIR__, 2) . '/.env';
        $db = is_readable($envFile) ? parse_ini_file($envFile, false, INI_SCANNER_RAW) : false;
        if (!$db || !isset($db['DB_HOST'], $db['DB_NAME'], $db['DB_USER'], $db['DB_PASSWORD'])) {
            error_log("tombstone: missing or incomplete database config $envFile");
            die("<h2>The tombstone generator is not configured.</h2>");
        }

        $conn = new mysqli($db['DB_HOST'], $db['DB_USER'], $db['DB_PASSWORD'], $db['DB_NAME']);
        if ($conn->connect_error) {
            error_log("tombstone: database connection failed: " . $conn->connect_error);
            die("<h2>The tombstone generator cannot reach its database.</h2>");
        }

        // ### find the artwork
        // LEFT JOINs keep artworks with no linked creator, which INNER JOINs
        // would drop. Place of origin comes from a subquery, so a missing
        // place (37.2629 has none) returns NULL instead of dropping the row.
        // The artist's name appears only when the creator record has a
        // gender. Records without one include cultures such as "Sasanian",
        // which the place of origin replaces, but also some named artists,
        // whose names are dropped too.
        $sql = "SELECT
    TRIM(CASE
        WHEN creator.gender IS NOT NULL THEN art.creator_search_string
        ELSE NULL
    END) AS creator_search_string,
    TRIM(art.title) AS title,
    TRIM((
        SELECT location
        FROM em_geography_other
        WHERE art = art.id
        LIMIT 1
    )) AS place_of_origin,
    TRIM(art.date) AS date,
    TRIM(art.credit) AS credit,
    TRIM(art.number) AS number,
    art.id,
    art.route
FROM
    em_art AS art
    LEFT JOIN em_art_creators AS a_c ON art.id = a_c.art
    LEFT JOIN em_creators AS creator ON a_c.creator = creator.id
WHERE
    art.number = ?
LIMIT 1";

        // A bound parameter keeps the typed number out of the SQL text.
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $accessionNumber);
        $stmt->execute();

        // ### show the tombstone
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $number = htmlspecialchars($row['number'], ENT_QUOTES);
                echo "<div id='tombstone'>";
                echo "<p>" . tombstone_html($row) . "</p>";
                echo "<p>URL: <a href='https://purl.thewalters.org/art/$number'>purl.thewalters.org/art/$number</a></p>";
                echo "</div>";


                echo "<button onclick='toggleAccessionNumber()'>Toggle Accession Number</button>";
                echo "<button onclick='toggleItalics()'>Toggle Italics</button>";
            }
        } else {
            echo "<h2>No results found for the provided Accession Number.</h2>";
        }

        $stmt->close();
        $conn->close();
    }
    ?>
</body>
</html>
