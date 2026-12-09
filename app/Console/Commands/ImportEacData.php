<?php

namespace App\Console\Commands;

use App\Classes\EacImporter;
use App\Models\Parserlog;
use Illuminate\Console\Command;
use Throwable;

class ImportEacData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:import-eac-data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import EAC data from the EAC website.';

    protected $eacImporter;

    public function __construct(EacImporter $eacImporter)
    {
        parent::__construct();
        $this->eacImporter = $eacImporter;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $eacData = ['adjustments' => [], 'rejected' => []];
        try {
            $eacData = $this->eacImporter->importAdjustmentData();
            foreach ($eacData['rejected'] as $rejected) {
                Parserlog::create([
                    'type' => 'Fuel Adjustment Parse',
                    'status' => 'error',
                    'message' => 'Rejected fuel adjustment month: '.$rejected,
                ]);
            }
            $this->info('EAC Fuel Adjustment data paresed successfully.');
            Parserlog::create([
                'type' => 'Fuel Adjustment Parse',
                'status' => 'success',
                'message' => 'Fuel Adjustment data parsed from EAC website successfully.',
            ]);
        } catch (Throwable $e) {
            $this->error('An error occurred while parsing the EAC Fuel Adjustment data from the site: '.$e->getMessage());
            Parserlog::create([
                'type' => 'Fuel Adjustment Parse',
                'status' => 'error',
                'message' => 'Error parsing Fuel Adjustment data: '.$e->getMessage(),
            ]);

            return self::FAILURE;
        }

        try {
            $created = $this->eacImporter->saveAdjustmentData($eacData['adjustments']);
            if ($created == 0) {
                $message = 'No new Fuel Adjustment records created.';
            } elseif ($created == 1) {
                $message = '1 new Fuel Adjustment record created.';
            } else {
                $message = $created.' new Fuel Adjustment records created.';
            }
            $this->info('EAC Fuel Adjustment data imported successfully.');
            Parserlog::create([
                'type' => 'Fuel Adjustment Import',
                'status' => 'success',
                'message' => $message,
            ]);
        } catch (Throwable $e) {
            $this->error('An error occurred while importing the Fuel Adjustment data: '.$e->getMessage());
            Parserlog::create([
                'type' => 'EAC Import',
                'status' => 'error',
                'message' => 'Error importing EAC Fuel Adjustment data: '.$e->getMessage(),
            ]);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
