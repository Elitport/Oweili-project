<?php
/* =====================================================================
 *  studio_lib.php — the studio mood photos (5 Nov 2026)
 *
 *  Photos of an artist's studio that give the site its atmosphere. They
 *  are MOOD photos only: never shown as artworks for sale, never as the
 *  work of an ERTSSAM artist, never in the Gallery, the sitemap or as an
 *  artwork's share picture.
 *
 *  FULL-SCREEN photos (owner, 6 Nov 2026, second version): every photo fills
 *  the whole screen again (object-fit: cover), but the layer is the size of
 *  the SCREEN, never the page, so a long page never zooms it in; and each
 *  photo keeps its main subject in view (OW_STUDIO_FOCUS). No blurred fill.
 *  Files: assets/img/studio/<key>-<width>.<avif|webp|jpg>, made once from the
 *  owner's originals in their own shape (compressed, hidden data removed).
 *  The browser picks the width it needs for the screen, and the lightest
 *  format it can show (AVIF, then WebP, then JPEG).
 *
 *    owStudioPhoto($key, $eager)   the <picture> (lazy unless $eager)
 *    owStudioHas($key)             true when the files exist
 *    owStudioBackdrop(...$keys)    the photo as the background of the WHOLE
 *                                  page (the first key whose files exist):
 *                                  a still layer behind everything with a soft
 *                                  veil (light and dark mode). It is a fixed
 *                                  layer, not background-attachment: fixed,
 *                                  so it also stays still on iPhone
 *
 *  Where (owner, 6 Nov 2026): hand painting the landscape → Gallery; brushes
 *  in jars → Join as an artist; hand on the palette → Commissions; paint
 *  buckets → Art Styles; woman looking at framed paintings → Art
 *  Events, Artist Spotlights, Art Education, articles and Institutes; studio
 *  table → Support; pink palette → Sign in and the Join pages (and Gifts);
 *  paint-splattered cloth → the 404 page.
 * ===================================================================== */
require_once __DIR__ . '/er_paths.php';

const OW_STUDIO = [
    // key => [widths made, original width, original height, alt EN, alt AR, tiny copy (for the blurred fill)]
    'pink-palette' => [[640, 960, 1280, 1500], 1500, 1125,
        'A wooden palette with pink and orange paint beside paint brushes',
        'لوحة ألوان خشبية بألوان وردية وبرتقالية بجانب فُرَش الرسم',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACADASIAAhEBAxEB/8QAFwABAQEBAAAAAAAAAAAAAAAABQAEBv/EACUQAAIBAwQCAQUAAAAAAAAAAAECAwAEEQUSIVExQXEiMmGhsf/EABgBAAMBAQAAAAAAAAAAAAAAAAACBAED/8QAHREAAgICAwEAAAAAAAAAAAAAAAECAyEiBBESMf/aAAwDAQACEQMRAD8A7MGgdcvXJmto2KtwBilYL22nlaKOUGRWK7TwSR5x3QuswGfUWNvFul2gHB5bAzjHeKS1SktWdeN5jZsczLei3RndSSp+0Hkmkop1e0Goby1s4yCfR9jHdY9Vtr+Oe2mtrciSOQES427cVgMEt80jwkIUJaS3ORl/ZAHAJA+D+qE+nkps5E1LAzeZ0+0utV0pXixIsSZO7cCfqYZ8ZP8AKrB7trPaYmhljZlQxsTkg528+D7B+e6qqH8IUxO31WKZ99y4KSrsuEI46Dj8ej1Qd/aXGn69smZnhly0TqoJdccr8jr3VVWLMR3rZ0j/2Q=='],
    'studio-table' => [[640, 1280, 1920, 2000], 2000, 1333,
        'A studio table with brushes and paints',
        'طاولة مرسم عليها فُرَش وألوان',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACQDASIAAhEBAxEB/8QAGQAAAwEBAQAAAAAAAAAAAAAAAAMGBQEH/8QAKRAAAQMDAwMDBQEAAAAAAAAAAQIDBAARIRITMQVBYQYiMiNRgaGxcf/EABcBAAMBAAAAAAAAAAAAAAAAAAABAwT/xAAdEQACAgIDAQAAAAAAAAAAAAAAAQIRAyESMUEi/9oADAMBAAIRAxEAPwC66gsCPzzj9GsppaeoKafjn2N2Cr845FP6q+rbbYSAHXb6So2AAwfzmpeNKkdNQUuPFWyEK0tDCgRnP2xYmpy1tDS5aZZQ2W0uJcAIS4j4nt3p6jo1q2gQDYWH6/lSfVPUDceFGWl16Opa9SQkg+0Yzfsb5/yuzvULnUVRobF4+6dzeQcoQBcq8d8+KL9GovqirjOOOtcDWglCwM2UDRXn3T/VEtthZbWXS46tal2vqN+fGAMUU7aDjZreqZTEpyFDS59QrWoHgJUACL357Y81g9McfeTPZ206nFJ0t6LgEcjPn+0UUZFT0GKVx2Ol9BkzGkIVoQppo7TSkatRvfm/t+1KhlSmX2fgqLHcbtf4kAkAkfYk+M0UVlyXjxpxfpVfUmmT8qMqC4lqRtx1FCVBO4ci1r/kg0UUVrIro//Z'],
    'easels-class' => [[640, 1280, 1920, 2000], 2000, 1297,
        'Easels with blank canvases ready for an art class in a studio',
        'حوامل رسم عليها لوحات بيضاء جاهزة لدرس فني في مرسم',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACUDASIAAhEBAxEB/8QAGQABAQADAQAAAAAAAAAAAAAAAAYDBQcE/8QAKRAAAgEEAgECBQUAAAAAAAAAAQIDAAQRIQUSBkFREyIxcYEVFjKR8f/EABcBAQEBAQAAAAAAAAAAAAAAAAIDBAD/xAAaEQADAQEBAQAAAAAAAAAAAAAAAQIRAzFB/9oADAMBAAIRAxEAPwAvk9/b+L2nJKYWkkuJI37x6wBrQqy8a5F+W4eK8lVQ5d1IUYGjiuZC3vJfBLKGC1mklW/c9FjJOOujj2qx8f5Acfx9rbohZZrqZWCgkx52M/nVOmSn6WBkVXCEHJqf/c9lNyV/YPBMj2h6FyOwc56gADeyayzcjLDPYmRAxnZlYYx0AXI/Oc1O3U0kNzLeGOJQ0gkcAYLFJD1OceqnH9VywT02lxyXErHDNI+p07qfhtsfT21SofykKZLaDqesKMF+bGif9pTXRZ4F8nvpa/qb20zxk/wbGTs1ruCWSCS5kmSMo83dO2/qdnH2pSlUp4Z4trUb8hQmX+f13Xg5J4BC6rH99416YP3pSjRaDn3OSMs6dCSN4yckDWMn3pSlRRoZ/9k='],
    // the owner's wide photos for Art Events and Art Education (6 Nov 2026)
    'museum-walk' => [[640, 1280, 1920, 2000], 2000, 1331,
        'Visitors walking through a museum hall with carved stone reliefs on red walls',
        'زوار يتجولون في قاعة متحف بين نقوش حجرية على جدران حمراء',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwCHR55dW8L3NjMFUmIsJAh4x6/lXNadd3NuJY4cJvK/vMZIzjFTxW+npoUs+JDcjhcyHA/AVkxzPLNBEwMiKyYQH73I4rmhGLvY7arnBLmZ1WuWN5ZRRxC+ju47kDGVwY2yBg/n+hrN06KzFzPc3EjPtuliCrxkcknP1GK2tavDKlzHtEMUzLIFMwcJKvPb1/xrjbq+N2VV41AjG0HFNJ30RPtdNXqaF9dwyX9wZnAIkYKMdFB46UVhNtJ9Pb0orTkRH1mS6Gjb3I8jydpYt27VY/suecKYYAAR17ZoorCrJw2Lp/vF7xUtrOd7iWONf3kZwecc5xTJ7C5ikO9GDE5IIxRRT9rLnsRGlFxuQtA+eV5FFFFaqTIcFc//2Q=='],
    // the owner's photo for Art Events (7 Nov 2026): a concrete hall with posters, a glass roof and cafe tables
    'events-hall' => [[640, 1280, 1920, 2000], 2000, 1333,
        'A bright concrete hall with art posters on the wall, a glass roof and cafe tables',
        'قاعة خرسانية مضيئة بملصقات فنية على الجدار وسقف زجاجي وطاولات مقهى',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDibaGSdtsSFj39B9a6DT9PhtyHlxJIOR6D6Cs7TLvZbYDr+8Ubh6VqpdKcMzqAMc54p3MZXuaKKAh2jDZyD6Gt22vEmiw77GT+AfKPw+tcob2FUZTMhP16A1El3MXDx3yIO2yHPAP160ISujtFe1Kg7Q2e4QkUVx02o3UbgfbZn46rGgA9sEUU7jOftrBDFjLkHqBWjHp6FFTgKD3JyaKKdkS5Mt3Ftb/Zi0W1ZAOGI4z71HYQtdWjrJIrZGflUjHNFFK2oJuxeXTEKglMn1HeiiinZBdn/9k='],
    // the owner's photo for the Art Map (12 Nov 2026): a bright corridor with colourful paintings on wooden easels and benches
    'easels-corridor' => [[640, 1280, 1920, 2000], 2000, 1331,
        'A bright corridor with colourful paintings on wooden easels, benches and tall windows',
        'ممر مضيء فيه لوحات ملوّنة على حوامل خشبية ومقاعد ونوافذ طويلة',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwCKDVbaOUIDIy9CSmMGt2zmiuYlkhYMh6MK49ojFNJMYxsY8HJP1HtV/TLo7fLjMqo2fmBwRz2/nXO7nQrM67hF3MPlHemz3EKWqTCaFEkUMjSPgMCcZA6ms6509Fha6Nw06mNsZk6cdx2xUmsW8F5BYvFIixQJs2qRmmmDjoTywPO5ayvxNGOCyKCM9xRU2jW0VpZlBcK4Zy30yBxRV8yMbHDS36z2VnZhOUA3nOATjFTWjKr5UYHaiiiS1LizqNIvFdDZ3Co8MvGG6A1Z1jRV+zia2SSMxjP7sBz+WRmiipBuxzceralbr5dsYJkH8ZhOc+/NFFFGxJ//2Q=='],
    // the owner's photo for the Gallery (8 Nov 2026): a quiet gallery hall with framed photographs and a bench, in black and white
    'gallery-hall' => [[640, 1280, 1920, 2000], 2000, 1333,
        'A quiet gallery hall with framed photographs on white walls and a bench in the middle, in black and white',
        'قاعة عرض هادئة بصور مؤطرة على جدران بيضاء ومقعد في الوسط، بالأبيض والأسود',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABALDA4MChAODQ4SERATGCgaGBYWGDEjJR0oOjM9PDkzODdASFxOQERXRTc4UG1RV19iZ2hnPk1xeXBkeFxlZ2P/2wBDARESEhgVGC8aGi9jQjhCY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2NjY2P/wAARCAAYACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDop44preIRuv8AtYwahtrKBTvfacdj0rLivbaEZQDfjnaM1HNqltFA5ZVCdT8pA/nQB0RhtJl2+Wi/7oGari0iRt0bYweua56z1u1aU+QoyBklR0/WraanEEKhMA9Qq4/rQBsXk1ssoCyJ93saKwnuYGbK7MUUAYq3PyDBqK4Yywlcg5IP60UUARWaGFyxxyCOB75q359FFAEElyS3JooooA//2Q=='],
    'open-books' => [[640, 1280, 1920, 2000], 2000, 1253,
        'A stack of open books seen from the side, in black and white',
        'كومة من الكتب المفتوحة من الجانب، بالأبيض والأسود',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAXACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDBU63kFLq4B92UD/0Krf8ApuBJPqN4hIwYkeNsn1BZjgdOKj1OTwvHeC1Fv5gOA1xbyMQpPf3xU0GgwWkhe9vYIBHIRbPbR+bLJj+LC8gDPUmgCWzspL12NzFdX0CLuVbiFEQHsfMVh6HirJTUmXbZWmnkD/lnDBC+PzfNQ2mn2z7zb6/dBepxbOMe7c4z+NI2h6CHLy6ldtIerrEgOfXqTQAS2uuK+DommufUwRf0NFSrZaMgx/beqH/tsR+gNFAGbZ6ldTsrrPfzJnkCby8/ju4/KnOl2fm+ybifvGSUNuPqcg0UUAJ5rbs6i0kUESkhbTYC5PY/KMfXtVa6vbCK2FwdCi8ottV5rl3Zj+FFFAFIa1px5Gk2a+2ZP8aKKKAP/9k='],
    // the owner's photo for the 404 page (6 Nov 2026): a visitor walking alone through a dark gallery arch
    'gallery-arch' => [[640, 1280, 1920, 2000], 2000, 1999,
        'A visitor walking alone through a dark gallery arch towards framed paintings, in black and white',
        'زائر يمشي وحده عبر قوس معرض مظلم نحو لوحات مؤطرة، بالأبيض والأسود',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAkACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDzGnbTxx1pKvWtrcyx+ZFavOqA529h9KAKJGOtJT2YMWLKck/lTaACiiigCS2TzJ1X1rtNAijtYk82FyPmP+yw2jr+PSuV0doY7wS3DAKtdpBqOnzR4Eq5Ix1xigDjdcaN9Yu2hQKhk6Dpnv8ArWfXT6lZ2rCTyWUk8nnqa52WBos7gcdjQBFRRRQAUBiOhIoooAeJ5R/Gaazsx+Yk0UUAJRRRQB//2Q=='],
    // the owner's wide photos for About, Verify, Terms, Privacy and the email-confirm page (15 Nov 2026)
    'art-supplies' => [[640, 1280, 1530], 1530, 1333,   // cut on the left (owner, 29 Nov 2026) so the painted face in the corner never shows
        'Art supplies on a wooden table: paint tubes, brushes, coloured pencils and a palette with fresh paint',
        'أدوات رسم على طاولة خشبية: أنابيب ألوان وفُرَش وأقلام ملوّنة ولوحة ألوان',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDABIMDRANCxIQDhAUExIVGywdGxgYGzYnKSAsQDlEQz85Pj1HUGZXR0thTT0+WXlaYWltcnNyRVV9hnxvhWZwcm7/2wBDARMUFBsXGzQdHTRuST5Jbm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm5ubm7/wAARCAAcACADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDY1i7e0tQyFE3nYHY8qT3xis5ribV7WWN8R3UakiEcqeoJ56n+XFQ6hb6lf6as9wF/d5IjC4Yqf4iPX29KztOlmluoBCrPNDllwcFlA6E/hj6Vk5NuxqoWVzbU21hcxWredO3lYfzXzGDjpgjrxV/R2tLqS5+zW6pCrBdwPD+4HaqdleRXsrwTmOS6hUszBOD+GOPxq14dnVtIEqQiMM5AVRjJ4ya0VnqjNtq6ZKku9UmhffCV3DHJY1nwWyW1695EgiebKCFsdc9ueM4rD0fUJ4ILyJSGSOMyqrdmyP8AGlvbiSW9YO2RGEYD3bHJ+meKhyvY0UbXOliNu8/mPGYJ2BTngOPTPer8MPlLDCoVVU7gFGBgDFZXhuZrux82bBcOUB9hW3IfLidwASiErn6VotDJ6n//2Q=='],
    'cert-ribbons' => [[640, 1280, 1920, 2000], 2000, 1335,
        'Rolled white certificates tied with red ribbons on a wooden table',
        'شهادات بيضاء ملفوفة مربوطة بشرائط حمراء على طاولة خشبية',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwCJkSHmRgq5xk9zV6a1W2iBluI45GXIjZWJ9sgCoNIg+33wvbvcIYW/doFPJ9cgVq6vJJMUijt3aJsEyKrcEHoQOce/aubk9251wac1FmRHK0ikC3l3AZI25H51JqNutjFHNcSKqSHGSDgHHSiysm1FHjvVmKhwQx8za49RxW3f2sN3pr2TLJsKbVODkEdDRGndDrSjBpI5dojnjH50VkJqN3Y5tZovniO0h8gr7UVnysNDVhv7+CBYbe68uNRwAuar3GqamVZTqUoBGDtAH9KKKpzl3GoR7FO31G+tYFhi1CcRpwq7gcfpSvrOod7xz9cUUUKT7jcY9jMldpZnlkkLO5ySTRRRTEf/2Q=='],
    'pen-paper' => [[640, 1280, 1920, 2000], 2000, 1500,
        'A blank sheet of paper with a wooden fountain pen on a wooden table',
        'ورقة بيضاء وقلم حبر خشبي على طاولة خشبية',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAbACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDj2kCRsJPlbBAQ53bh2PpVGaXIiCDkDnnP1rurnSbe5mkdkCl8EuvXI71nweC7qW4RoiZFLZZsYA/E1EY8qHTUYq1ilpDzzxxrPuZQCqk+npWzEgDsioTheMH05/rWlbaZp9pCY7nUgJlBChUbCn3OOapQoyXL7xgow59QR/8AWqosbXUoyIwkZXycHjI5xRWnJawzSMzAgg44HWiqJJri5jtv3kgwibUP1Y4rrtMm+02i7iN6fK2P0NcmbeKe2dZk3AFW5PcHINbmisRqjICdphJI9SGH+NIbNts+p/OsXW9LFyBcxZEyD5gP4x/iK3GqJ6BHnVxdyxTFQAenP4UVc8RKseryKgAGAcD3ooGf/9k='],
    'wax-seal' => [[640, 1280, 1920, 2000], 2000, 1330,
        'A letter closed with a bronze wax seal, beside a seal stamp and a pen',
        'رسالة مختومة بختم شمع برونزي بجانب ختم وقلم',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDh4HV7zEEhiV8DDnaD6g44xVyaaLcbeMvK+MERLgn/AGR6L+posdLAZZJ3OQchUOMfjWsBJbQzC1WJFZcDAwQfUms3FGibsc/+8NwYmHljHzRjjp2Oepq2ltkdK0U0iGax3wkJdjIYs24Z9DRZW8tpZzCe0eSTqhjcnafQg5OPpQK3czGtyD0orR+02z8sXRuhXbnH5UUwshsBq0hPeiigEUkmj067LCUyttPyDAPPqa0rG8eUmSVxyMBVGAv49TRRRYaeo+4kgeXLqjHHVlBNFFFIZ//Z'],
    'envelopes' => [[640, 1280, 1920, 2000], 2000, 1333,
        'A hand holding paper envelopes over a white marble table',
        'يد تحمل أظرفا ورقية فوق طاولة رخامية بيضاء',
        'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACQDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDrhhRjgf0qB76NTtjzK3oOlRtdxqu4MCD0x3qjHJHJNKqEKwOQMjI75x6UnLWyKUdLs2YnEkat0JGcentUnfBwOKp23MmT2FWTIgJBYfTFUQULmytGmJ2up7hV4oq5H8y5Izk96KLILsy4dNhtImZAzbFJXcc7cDp71nw3k7z4/dKcbiRGMn6UUVlU02N6eqdzoYnURI3A3AfjTkl3xqdoy4yBRRWlzKwsCjy8kkZoooqiT//Z'],
];
/* The part of each photo that always stays in view when the photo fills the screen (owner,
   6 Nov 2026): "x% y%" of the photo, aimed at its main subject. A phone (tall screen) keeps the
   middle of a wide photo around this point; a computer (wide screen) keeps the band around it. */
const OW_STUDIO_FOCUS = [
    'pink-palette'  => '58% 30%',   // the palette (top) and the brushes
    'studio-table'  => '55% 75%',   // the studio table with its brushes and jars (lower part of the photo)
    'easels-class'  => '42% 55%',
    'museum-walk'   => '50% 0%',    // the arch (top of the photo) and the visitors walking under it; laptops trim only the floor
    'gallery-hall'  => '50% 50%',   // the framed photographs and the bench
    'easels-corridor' => '50% 50%', // the paintings on easels down the corridor
    'events-hall'   => '50% 50%',   // the posters on the wall and the tables below them
    'open-books'    => '50% 50%',   // the open pages
    'art-supplies' => '50% 50%', 'cert-ribbons' => '50% 55%', 'pen-paper' => '55% 60%', 'wax-seal' => '50% 55%', 'envelopes' => '45% 45%', 
    'gallery-arch'  => '40% 48%',   // the visitor in the lit arch   // the row of easels with their canvases
];
/* Where the page title card (and an empty-list card) sits on computers, so it stays away from the photo's
   main subject (owner, 6 Nov 2026): 'start' = the reading side (right in Arabic, left in English),
   'left' / 'right' = that side of the screen. Not listed = the middle */
const OW_STUDIO_SIDE = [];   // none for now: every page uses the same centred column as Art Institutes (owner, 6 Nov 2026)
/* The tiny first frames of the homepage videos (their blurred fill, index.php) */
const OW_HERO_TINY = [
    'paint' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAASACADASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwCXTfCdq1q/mPJ5jHAbPT8O9crqul3lvqksEsRZ+zRqSpHY+3FdI13PZTMLZFgErcrHJu2n3qKR5bmbcsxVmOSASu4+p65o5Lj2OWsrKeQnMMgAPJKGtlLEpEYmnMCpEZJfUkngD8K0bqWcskEazh2XAUAgfUDjvU0q3vk+VPpayKgyWljAA992aXKDN3T7a3MYJgiz67BV0qqD5AF+gxRRVSJRDIxxuyd3TOeapTyyBTh2H40UVIz/2Q==',   /* the home video since 20 Nov 2026 (owner): a hand painting an abstract canvas (Pexels 5008852) */
    'blue' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAA0JCgsKCA0LCgsODg0PEyAVExISEyccHhcgLikxMC4pLSwzOko+MzZGNywtQFdBRkxOUlNSMj5aYVpQYEpRUk//2wBDAQ4ODhMREyYVFSZPNS01T09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT09PT0//wAARCAAYACsDASIAAhEBAxEB/8QAGAAAAwEBAAAAAAAAAAAAAAAAAAQFBgH/xAAqEAACAgIABAUEAwEAAAAAAAABAgMRAAQFEiExEyJBUWEGgaGxMkJSwf/EABcBAQADAAAAAAAAAAAAAAAAAAQCAwX/xAAhEQEAAgIBAwUAAAAAAAAAAAABAAIDESEEgcESMVGhsf/aAAwDAQACEQMRAD8Azm3MX4gmyZD4kjHnu7u7B/GaqLk2+Hh5VpyLs/6HUEff/uQX1ojsLMjh0Leax/HNHuBORFiBaOx2F2AMQXo4tHPvKb4slMmrcSRLyzrsTT2spQEkC+ZifKOnb0GU5YJOHaEewdVN4EKXBUiiooEA9v3k7WjMwkiD8rtsleayD8X+MucK1pNOXZXbL+HNKfNI9+wUj0ArpXvhuqs1AHtL+k02VO8W4grLowbOqGSVgsnKOwPeqxeD6ijMKmaIK/qF6j7Xlrf1q12ROnlIHxmDl150kZTGRWFw5F3tjMuMtrROcO29DXtdjYZXK9f69b7XlMfUOpNJHBAXKAUGINhienX2wwx1h9SrBiaOI/peGnEVUx2Wk53PyfXFN/dk3Nbldm8NyrA3SsCW/QrDDIlS1i6cgeZKlmtLVH58Sto8RkSODX3G5hKKjaj5a6AEnvfe/nG5OHwSOXINn2OGGZduOZonH1+T/9k=',
];

function owStudioFile(string $key, int $w, string $ext): string {
    return 'assets/img/studio/' . $key . '-' . $w . '.' . $ext;
}

function owStudioHas(string $key): bool {
    return isset(OW_STUDIO[$key]) && is_file(__DIR__ . '/' . owStudioFile($key, OW_STUDIO[$key][0][0], 'jpg'));
}

/* The whole photo, fitted inside the screen. The browser is told how wide it really shows:
   the screen width, or less when the screen is wider than the photo's shape (sizes). */
function owStudioPhoto(string $key, bool $eager = false, string $class = 'ow-studio'): string {
    if (!owStudioHas($key)) return '';
    [$widths, $W, $H, $altEn, $altAr] = OW_STUDIO[$key];
    $b = owBase();
    $set = fn(string $ext): string => implode(', ', array_map(fn($w) => $b . owStudioFile($key, $w, $ext) . ' ' . $w . 'w', $widths));
    /* the photo fills the screen (cover): it is as wide as the screen, or wider on a tall screen */
    $sizes = ($class === 'ow-studio' ? '(max-width: 768px) 100vw, ' : '') . 'max(100vw, ' . round(100 * $W / $H, 1) . 'vh)';
    $focus = OW_STUDIO_FOCUS[$key] ?? '50% 50%';
    $h = '<picture class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '">';
    foreach (['avif' => 'image/avif', 'webp' => 'image/webp'] as $ext => $mime) $h .= '<source type="' . $mime . '" srcset="' . $set($ext) . '" sizes="' . $sizes . '">';
    $h .= '<img src="' . $b . owStudioFile($key, $widths[0], 'jpg') . '" srcset="' . $set('jpg') . '" sizes="' . $sizes . '"'
        . ' width="' . $W . '" height="' . $H . '" style="object-position:' . $focus . '" decoding="' . ($eager ? 'sync' : 'async') . '"'
        . ($eager ? ' fetchpriority="high"' : ' loading="lazy"')
        . ' alt="' . htmlspecialchars($altEn . ' · ' . $altAr, ENT_QUOTES, 'UTF-8') . '">';
    return $h . '</picture>';
}

/* The blurred fill: the photo's tiny copy as a CSS value (--ow-tiny), blurred by ertssam.css */
function owStudioTinyVar(string $key): string {
    $t = OW_STUDIO[$key][5] ?? (OW_HERO_TINY[$key] ?? '');
    return $t === '' ? '' : '--ow-tiny:url(' . $t . ')';
}

/* The photo behind the whole page. Printed right after <body>. A layer the size of the screen,
   fixed (it never grows with a long page): the blurred fill, then the whole photo on top.
   The body becomes see-through so the layer shows behind every section. */
/* Phones (owner, 7 Nov 2026): the whole photo sits at the top of the page at full width and fades into this colour,
   the average of the photo's own bottom edge, which then fills the rest of the page (ertssam.css, 768 px and narrower) */
const OW_STUDIO_UNDER = [
    'easels-class' => '#7c9ca7', 'gallery-arch' => '#020202', 'museum-walk' => '#633f1b', 'events-hall' => '#4b6b6c', 'gallery-hall' => '#404040', 'easels-corridor' => '#8b7f73', 'open-books' => '#4f4f4f', 'pink-palette' => '#827d73',
    'studio-table' => '#8c8572',
    'art-supplies' => '#947f74', 'cert-ribbons' => '#67381d', 'pen-paper' => '#c6c6c8', 'wax-seal' => '#544a43', 'envelopes' => '#b7ada7',
];
function owStudioBackdrop(string ...$keys): string {
    foreach ($keys as $k) {
        if (!owStudioHas($k)) continue;
        /* the tiny copy sits behind the photo only until it has loaded (no white flash), never as a frame */
        $t = OW_STUDIO[$k][5] ?? '';
        $vars = '--ow-pos:' . (OW_STUDIO_FOCUS[$k] ?? '50% 50%')
              . ($t !== '' ? ';--ow-tiny:url(' . $t . ')' : '');
        $side = OW_STUDIO_SIDE[$k] ?? '';
        $under = OW_STUDIO_UNDER[$k] ?? '';
        $ratio = round(OW_STUDIO[$k][2] / OW_STUDIO[$k][1], 4);   // the photo's height for its width (phones keep the page below it)
        return '<style>html body{background:transparent!important}:root{' . ($under !== '' ? '--ow-under:' . $under . ';' : '') . '--ow-ratio:' . $ratio . '}</style><div class="ow-backdrop" style="' . $vars . '"'
             . ($side !== '' ? ' data-side="' . $side . '"' : '') . '>'
             . owStudioPhoto($k, true, 'ow-studio') . '</div>';
    }
    return '';
}
