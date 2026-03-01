<?php

namespace App\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Box\Spout\Reader\Common\Creator\ReaderEntityFactory;

#[AsCommand(
    name: 'zagruzka',
    description: ' '
)]
class ZagruzkaCommand extends Command
{
    protected function configure(): void
    {
        $this->addArgument('file', InputArgument::REQUIRED, 'название файла');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $file = $input->getArgument('file');
        $filePut = __DIR__ . '/files/' . $file;

        $log = __DIR__ . '/log/log.log';
        $logDir = dirname($log);

        if (!is_dir($logDir)) mkdir($logDir, 0777, true);


        $logger = function ($message, $level = 'INFO') use ($log) {
            $date = date('Y-m-d H:i:s');
            file_put_contents($log, "[$date] [$level] $message" . PHP_EOL, FILE_APPEND);
        };


        $logger("Начало обработки: $file");


        try {

            $reader = ReaderEntityFactory::createCSVReader($filePut);
            $reader->setFieldDelimiter(';');
            $reader->open($filePut);

        } catch (\Exception $e) {

            $logger("Ошибка: " . $e->getMessage(), 'ERROR');
            $io->error("Не удалось открыть файл");

            return Command::FAILURE;
        }


        $totalRows = 0;
        $progressBar = $io->createProgressBar($totalRows);
        $progressBar->setFormat(' %current%/%max% [%bar%] %percent:3s%% ');
        $progressBar->start();

        foreach ($reader->getSheetIterator() as $sheet) {
            $rows = [];
            $invalidEmails = [];
            $processed = 0;
            $rowIndex = 0;

            foreach ($sheet->getRowIterator() as $row) {

                $cells = $row->getCells();

                $rowData = [];
                $totalRows++;
                foreach ($cells as $cell) {

                    $rowData[] = $cell->getValue();
                }

                if ($rowIndex > 0 && isset($rowData[1])) {
                    $email = $rowData[1];
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !empty($email)) {
                        $invalidEmails[] = [$rowIndex + 1, $email];
                        $logger("Неправильная почта в строке " . ($rowIndex + 1) . ": $email", 'WARNING');
                    }
                }
                $rows[] = $rowData;

                $rowIndex++;
                $processed++;
                $progressBar->setMessage("Строка $processed из $totalRows");
                $progressBar->advance();
            }

            $progressBar->finish();

            $io->newLine(2);

            if (!empty($rows)) {

                $headers = array_shift($rows);
                $io->table($headers, $rows);

            }
        }

        $reader->close();

        if (!empty($invalidEmails)) {

            $io->warning('Неправильные email:');
            $io->table(['Строка', 'Email'], $invalidEmails);
            $logger("Найдено " . count($invalidEmails) . " неправильных почт", 'WARNING');
        } else {

            $io->success('Все почты правильные');
            $logger("Все правильно", 'INFO');
        }

        
        $logger("Обработка завершена");


        return Command::SUCCESS;
    }
}