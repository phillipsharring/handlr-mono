<?php

declare(strict_types=1);

it('nests transactions as savepoints on MySQL', function () {
    $db = testDb();
    $db->execute('CREATE TABLE `t` (`v` VARCHAR(20)) ENGINE=InnoDB');
    $rows = fn(): array => $db->execute('SELECT `v` FROM `t` ORDER BY `v`')->fetchAll(PDO::FETCH_COLUMN);

    $db->beginTransaction();                       // the test kit's
    $db->execute("INSERT INTO `t` VALUES ('kept')");
    $db->beginTransaction();                       // a handler's, rolled back
    $db->execute("INSERT INTO `t` VALUES ('undone')");
    $db->rollBack();
    $db->beginTransaction();                       // a handler's, committed
    $db->execute("INSERT INTO `t` VALUES ('released')");
    $db->commit();

    expect($rows())->toBe(['kept', 'released']);

    $db->rollBack();                               // the test ends
    expect($rows())->toBe([]);
    expect($db->inTransaction())->toBeFalse();
});
