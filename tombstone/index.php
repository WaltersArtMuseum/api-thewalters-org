<?php
// # TOMBSTONE GENERATOR
// Writes "tombstone" caption text for any online Walters collection object.
// Enter an Accession Number, and it returns text.
// Format follows the "Objects in the collection" rules
// in the Marketing and Communications section of the museum's style guide.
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
// : the last segment of an often-longer history of accession, or "provenance".
//
// Usage: open /tombstone/index.php?accessionNumber=37.2629 to get
//   William Mulready, Ira Aldridge in the Role of Shakespeare's "Othello",
//   ca. 1826. Gift of the Honorable Francis D. Murnaghan, Jr., 1987,
//   acc. no. 37.2629
//
// Format:
//   artist (when known), title, date. credit line, acc. no. xx.yyy
//   : Antoine-Louis Barye, Bear Hunt (detail), 1834–38. Acquired by William T. Walters, before 1889, acc. no. 27.183
//   : Giorgio Vasari I, Jacob’s Dream, 1557–58. Gift of the Dr. Francis D. Murnaghan Fund, 1973, acc. no. 37.2508
//
//
// When no artist is known
//   title, place of origin, date. credit line, acc. no. xx.yyy
//   the place of origin follows the title instead:
//   Panel Portrait of a Woman, Egypt, 2nd century CE. Acquired by Henry
//   Walters, 1912, acc. no. 32.5
//
// The facts come from the collections database behind art.thewalters.org.
// Most of the collection is represented in this database, though not all.
// The page reads it with a read-only login.

// Runtime errors stay off the page, where they could expose paths or
// database details, even if the server's php.ini setting ever changes.
// Parse errors in this file still depend on php.ini, since this line runs
// only once the file has compiled.
ini_set('display_errors', '0');


// ## Tombstone Text -----------------------------------------------------------

// ### names that are not artists
// Some creator records name a nationality, region, or ancient culture
// instead of a person. The style guide leaves the artist out for those works
// and names the place of origin instead. Names that are also an artwork's
// "culture" value are caught by the creator query; these are the rest,
// picked by hand from the collection data. Add a name here when a tombstone
// shows a nationality as the artist.
const NATIONALITY_CREATORS = [
    'Afghani', 'African', 'Algerian', 'Asian', 'Avaric', 'Balinese', 'Balkan',
    'Bangladeshi', 'Bengal', 'Bolivian', 'British', 'Bulgarian', 'Campanian',
    'Central American', 'Chiriquí', 'Circassian', 'Congolese', 'Cretan',
    'Danish', 'Ecuadorian', 'Filipino', 'Flanders', 'Franco-Flemish',
    'Germany', 'Greco-Egyptian', 'Greco-Phoenician', 'Guatemalan',
    'Himalayan', 'Honduran', 'Ica', 'India', 'Indonesian', 'Iran', 'Iraqi',
    'Irish', 'Irish Celtic', 'Javanese', 'Kashan', 'Koban', 'Laotian',
    'Lombard', 'Mediterranean', 'Meroitic', 'Merovingian', 'Milanese',
    'Native North American', 'Nigerian', 'North Italian', 'Northern French',
    'Pakistan', 'Pakistani', 'Palestinian', 'Polish', 'Pontic', 'Portuguese',
    'Pre-Columbian', 'Puebloan', 'Puerto Rican', 'Quimbaya', 'Scottish',
    'Siamese', 'Siberian', 'Sierra Leonian', 'South American',
    'Southern Indian', 'Swedish', 'Swiss', 'Tarascan', 'Ukrainian', 'Urartean',
];

// ### place names for cultures
// The guide gives the place an object was made, not a national identity
// ("Egypt, not Egyptian"). When a record has no place of origin, the
// creator's culture name stands in, translated here to a place. A name
// missing from this list prints no place and is written to the error log.
const PLACE_FOR_NATIONALITY = [
    // modern nationalities
    'Afghani' => 'Afghanistan', 'Algerian' => 'Algeria',
    'American' => 'United States', 'Armenian' => 'Armenia',
    'Austrian' => 'Austria', 'Balinese' => 'Indonesia (Bali)',
    'Bangladeshi' => 'Bangladesh', 'Bolivian' => 'Bolivia',
    'British' => 'United Kingdom', 'Bulgarian' => 'Bulgaria',
    'Burmese' => 'Myanmar', 'Cambodian' => 'Cambodia', 'Chinese' => 'China',
    'Cypriot' => 'Cyprus', 'Danish' => 'Denmark', 'Dutch' => 'Netherlands',
    'Ecuadorian' => 'Ecuador', 'English' => 'England',
    'Ethiopian' => 'Ethiopia', 'Filipino' => 'Philippines',
    'Flanders' => 'Belgium', 'Flemish' => 'Belgium', 'French' => 'France',
    'German' => 'Germany', 'Germany' => 'Germany', 'Guatemalan' => 'Guatemala',
    'Honduran' => 'Honduras', 'India' => 'India', 'Indonesian' => 'Indonesia',
    'Iranian' => 'Iran', 'Iraqi' => 'Iraq', 'Irish' => 'Ireland',
    'Irish Celtic' => 'Ireland', 'Italian' => 'Italy', 'Japanese' => 'Japan',
    'Javanese' => 'Indonesia (Java)', 'Kashan' => 'Iran (Kashan)',
    'Laotian' => 'Laos', 'Lombard' => 'Italy (Lombardy)',
    'Milanese' => 'Italy (Milan)', 'Nepalese' => 'Nepal',
    'Nigerian' => 'Nigeria', 'North Italian' => 'Northern Italy',
    'Northern French' => 'Northern France', 'Pakistan' => 'Pakistan',
    'Pakistani' => 'Pakistan', 'Persian' => 'Iran', 'Peruvian' => 'Peru',
    'Polish' => 'Poland', 'Portuguese' => 'Portugal',
    'Puerto Rican' => 'Puerto Rico', 'Russian' => 'Russia',
    'Scottish' => 'Scotland', 'Siamese' => 'Thailand',
    'Sierra Leonian' => 'Sierra Leone', 'Southern Indian' => 'Southern India',
    'Spanish' => 'Spain', 'Swedish' => 'Sweden', 'Swiss' => 'Switzerland',
    'Syrian' => 'Syria', 'Thai' => 'Thailand', 'Turkish' => 'Turkey',
    'Ukrainian' => 'Ukraine', 'Venetian' => 'Italy (Venice)',
    'Yemeni' => 'Yemen',
    // ancient and historic cultures
    'Anglo-Saxon' => 'England', 'Avaric' => 'Russia (Dagestan)',
    'Babylonian' => 'Iraq', 'Byzantine' => 'Byzantine Empire',
    'Campanian' => 'Italy (Campania)', 'Celtic' => 'Europe',
    'Circassian' => 'Caucasus', 'Cretan' => 'Greece (Crete)',
    'Egyptian' => 'Egypt', 'Egypto-Roman' => 'Egypt',
    'Etruscan' => 'Italy (Etruria)', 'Greco-Egyptian' => 'Egypt',
    'Greco-Roman' => 'Roman Empire', 'Greek' => 'Greece',
    'Koban' => 'Russia (North Caucasus)', 'Langobardic' => 'Italy',
    'Merovingian' => 'France', 'Meroitic' => 'Sudan',
    'Mesopotamian' => 'Iraq', 'Neo-Babylonian' => 'Iraq',
    'Ostrogothic' => 'Italy', 'Pontic' => 'Turkey (Pontus)',
    'Roman' => 'Roman Empire', 'Sasanian' => 'Iran', 'Urartean' => 'Armenia',
    // regions and peoples
    'African' => 'Africa', 'Asian' => 'Asia', 'Balkan' => 'Balkans',
    'Central American' => 'Central America',
    'Chiriquí' => 'Panama (Chiriquí)', 'Congolese' => 'Congo',
    'European' => 'Europe', 'Franco-Flemish' => 'France or Belgium',
    'Himalayan' => 'Himalayas', 'Ica' => 'Peru', 'Inuit' => 'Arctic',
    'Islamic' => 'Islamic world', 'Mediterranean' => 'Mediterranean',
    'Native North American' => 'North America',
    'Near Eastern' => 'Near East', 'Netherlandish' => 'Netherlands',
    'Palestinian' => 'Palestine', 'Pre-Columbian' => 'the Americas',
    'Puebloan' => 'United States', 'Quimbaya' => 'Colombia',
    'Scandinavian' => 'Scandinavia', 'Shipibo-Conibo' => 'Peru',
    'Siberian' => 'Russia (Siberia)', 'South American' => 'South America',
    'Tarascan' => 'Mexico', 'Tibetan' => 'Tibet',
    // cultures seen only on objects with no "Place of Origin" row
    'Burgundian' => 'France (Burgundy)', 'Coptic' => 'Egypt',
    'Frankish' => 'France or Germany', 'Gallo-Roman' => 'France',
    'Italic' => 'Italy', 'Korean' => 'Korea', 'Levantine' => 'Levant',
    'Neo-Assyrian' => 'Iraq', 'Northern European' => 'Northern Europe',
    'Phoenician' => 'Lebanon', 'Sumerian' => 'Iraq',
    'Viking' => 'Scandinavia', 'Visigothic' => 'Spain',
    // "Jewish" names a religion, not a place, so it has no entry.
];

// Placeholder names such as "Anonymous" or "unidentified (outside of print,
// hard to read)" mean nobody is named at all.
const PLACEHOLDER_CREATOR = '/^(anonymous|unidentified|unknown)\b/i';

// Returns the tombstone as HTML, in the "Objects in the collection" format
// of the style guide's Marketing and Communications section:
//   Artist, Title, date. Credit line, acc. no. 00.000
//   Title, Place of origin, date. Credit line, acc. no. 00.000 (no artist)
// $row is one em_art row (title, place_of_origin, date, credit, number);
// $creators lists its creators in record order, each with name and
// is_culture. Blank fields drop out along with their commas. Every value is
// escaped, because titles and credit lines contain characters such as & and ".
function tombstone_html(array $row, array $creators): string {
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE);
    $number = $e($row['number']);
    // A few recorded places are themselves nationality words ("German").
    $place = trim((string) $row['place_of_origin']);
    $place = PLACE_FOR_NATIONALITY[$place] ?? $place;
    // The date loses its parenthetical, such as a period name ("(Edo)").
    // Innermost groups go first, so nested ones ("(Edo period (1603-1868))")
    // come out whole.
    $date = (string) $row['date'];
    do {
        $before = $date;
        $date = preg_replace('/\s*\([^()]*\)/', '', $date) ?? '';
    } while ($date !== $before);
    $date = trim($date);
    // The guide requires the credit line exactly as written in the record.
    // The one exception is a sentence-final period ("1910."), dropped so the
    // line does not read "1910., acc. no."; abbreviations such as "Inc." and
    // "N.Y." keep theirs, since a period after a number or a word of four or
    // more letters is the only kind removed.
    $credit = trim((string) $row['credit']);
    $credit = preg_replace('/(?<=[0-9]|[A-Za-z]{4})\.$/', '', $credit) ?? $credit;

    // ### artist
    // The artist is the first creator in record order (the position TMS
    // displays them in) who is a person; the export has no "primary
    // creator" flag, so display order stands in for it. Culture and nationality names (Sasanian, French, Swiss)
    // and placeholders (Anonymous) are skipped; the first culture name is
    // kept as a stand-in for a missing place of origin.
    $artist = '';
    $culture = '';
    foreach ($creators as $c) {
        $name = trim((string) $c['name']);
        if ($name === '' || preg_match(PLACEHOLDER_CREATOR, $name)) {
            continue;
        }
        if ($c['is_culture'] || in_array($name, NATIONALITY_CREATORS, true)) {
            $culture = $culture !== '' ? $culture : $name;
        } else {
            $artist = $name;
            break;
        }
    }

    $parts = [];
    if ($artist !== '') {
        $parts[] = $e($artist);
    }
    $parts[] = "<a href='https://purl.thewalters.org/art/$number'><em id='title' style='font-style: italic;'>" . $e($row['title']) . "</em></a>";
    if ($artist === '') {
        $geography = $place;
        if ($geography === '' && $culture !== '') {
            // An unmapped culture name would print a national identity
            // ("Egyptian"), which the guide forbids; log it for the list.
            $geography = PLACE_FOR_NATIONALITY[$culture] ?? '';
            if ($geography === '') {
                error_log("tombstone: no place for culture '$culture'; add it to PLACE_FOR_NATIONALITY");
            }
        }
        if ($geography !== '') {
            $parts[] = $e($geography);
        }
    }
    if ($date !== '') {
        $parts[] = $e($date);
    }

    // Elements are joined by commas and the date ends with a period; the
    // credit line and accession number are joined by a comma, and nothing
    // follows the number.
    // A date that already ends in one ("n.d.") gets no second period.
    $html = implode(', ', $parts);
    // Checks the visible text, since a title ending in "." sits inside tags.
    if (!str_ends_with(strip_tags($html), '.')) {
        $html .= '.';
    }
    if ($credit !== '') {
        $html .= ' ' . $e($credit);
    }
    $html .= "<span id='accNumOutput'>" . ($credit !== '' ? ', ' : ' ') . 'acc. no. ' . $number . "</span>";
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
        // A crafted URL (?accessionNumber[]=x) sends an array, not a string.
        $accessionNumber = is_string($_GET['accessionNumber']) ? trim($_GET['accessionNumber']) : '';
        if (!preg_match('/^[a-zA-Z0-9.-]+$/u', $accessionNumber)) {
            echo "<h2>Invalid Accession Number format.</h2>";
            exit;
        }

        // ### connect to the database
        // The login lives in .env outside the repo, because the repo is
        // public. A missing .env or a failed connection is logged, and
        // visitors see only a short notice, never host or user details.
        // mysqli throws on a failed connection (the PHP 8.1+ default).
        $envFile = dirname(__DIR__, 2) . '/.env';
        $db = is_readable($envFile) ? parse_ini_file($envFile, false, INI_SCANNER_RAW) : false;
        if (!$db || !isset($db['DB_HOST'], $db['DB_NAME'], $db['DB_USER'], $db['DB_PASSWORD'])) {
            error_log("tombstone: missing or incomplete database config $envFile");
            die("<h2>The tombstone generator is not configured.</h2>");
        }

        try {
            $conn = new mysqli($db['DB_HOST'], $db['DB_USER'], $db['DB_PASSWORD'], $db['DB_NAME']);
        } catch (mysqli_sql_exception $ex) {
            error_log("tombstone: database connection failed: " . $ex->getMessage());
            die("<h2>The tombstone generator cannot reach its database.</h2>");
        }

        // ### find the artwork
        // An artwork's geography rows also hold places depicted, places of
        // discovery and places of binding, so only "Place of Origin" counts,
        // taking the first in the art site's order (by id) when there are
        // several. The guide's caption names just the country ("Egypt", not
        // "Egypt, Faiyum"), which TMS keeps as its own field in
        // em_import_geography; the full location is the fallback when that
        // field is empty. The subquery leaves an artwork with no place on
        // record (37.2629 has none) in the results.
        $sql = "SELECT
    TRIM(art.title) AS title,
    TRIM((
        SELECT COALESCE(NULLIF(TRIM(i.Country), ''), g.location)
        FROM em_geography_other AS g
            LEFT JOIN em_import_geography AS i ON i.ObjGeographyID = g.uniqid
        WHERE g.art = art.id AND g.type = 'Place of Origin'
        ORDER BY g.id
        LIMIT 1
    )) AS place_of_origin,
    TRIM(art.date) AS date,
    TRIM(art.credit) AS credit,
    TRIM(art.number) AS number,
    art.id
FROM em_art AS art
WHERE art.number = ?
LIMIT 1";

        // A bound parameter keeps the typed number out of the SQL text.
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $accessionNumber);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        // ### find its creators
        // In record order, each flagged when its name is also a culture
        // (Sasanian, French), which marks it as no identified artist.
        $creators = [];
        if ($row) {
            $creatorSql = "SELECT
    c.name,
    c.name IN (SELECT culture FROM em_art WHERE culture IS NOT NULL) AS is_culture
FROM em_art_creators AS ac
    JOIN em_creators AS c ON c.id = ac.creator
WHERE ac.art = ?
ORDER BY ac.position";
            $stmt = $conn->prepare($creatorSql);
            $stmt->bind_param("i", $row['id']);
            $stmt->execute();
            $creators = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        // ### show the tombstone
        if ($row) {
            $number = htmlspecialchars($row['number'], ENT_QUOTES);
            echo "<div id='tombstone'>";
            echo "<p>" . tombstone_html($row, $creators) . "</p>";
            echo "<p>URL: <a href='https://purl.thewalters.org/art/$number'>purl.thewalters.org/art/$number</a></p>";
            echo "</div>";
            echo "<button onclick='toggleAccessionNumber()'>Toggle Accession Number</button>";
            echo "<button onclick='toggleItalics()'>Toggle Italics</button>";
        } else {
            echo "<h2>No results found for the provided Accession Number. Try your search in TMS or ResourceSpace.</h2>";
        }

        $conn->close();
    }
    ?>
</body>
</html>
