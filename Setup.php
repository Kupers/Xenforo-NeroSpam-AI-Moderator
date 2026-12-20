<?php

namespace Kuper\NeroSpam;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;
use XF\Db\Schema\Alter;
use XF\Db\Schema\Create;

class Setup extends AbstractSetup
{
    use StepRunnerInstallTrait;
    use StepRunnerUninstallTrait;
    use StepRunnerUpgradeTrait;

    public function installStep1()
    {
        $this->schemaManager()->alterTable('xf_thread', function (Alter $table) {
            $table->addColumn('nerospam_enabled', 'tinyint')->setDefault(1);
            $table->addColumn('nerospam_ai_config', 'text')->nullable();
        });
    }

    public function installStep2()
    {
        $this->schemaManager()->createTable('xf_nero_spam_log', function (Create $table) {
            $table->addColumn('log_id', 'int')->autoIncrement();
            $table->addColumn('content_type', 'varchar', 50);
            $table->addColumn('content_id', 'int')->unsigned();
            $table->addColumn('user_id', 'int')->unsigned()->setDefault(0);
            $table->addColumn('action', 'varchar', 20);
            $table->addColumn('score', 'decimal', '3,2')->setDefault('0');
            $table->addColumn('category', 'varchar', 50);
            $table->addColumn('username', 'varchar', 50)->setDefault('');
            $table->addColumn('reason', 'text')->nullable();
            $table->addColumn('llm_raw', 'text')->nullable();
            $table->addColumn('content_url', 'varchar', 255)->nullable();
            $table->addColumn('content_excerpt', 'varchar', 255)->nullable();
            $table->addColumn('source', 'varchar', 20);
            $table->addColumn('sfs_submitted', 'tinyint')->unsigned()->setDefault(0);
            $table->addColumn('ip', 'varbinary', 16);
            $table->addColumn('log_date', 'int')->unsigned();
            $table->addKey(['content_type', 'content_id'], 'idx_content');
            $table->addKey(['user_id'], 'idx_user');
            $table->addKey(['log_date'], 'idx_date');
        });
    }

    public function installStep3()
    {
        $this->schemaManager()->createTable('xf_nero_spam_queue', function (Create $table) {
            $table->addColumn('queue_id', 'int')->autoIncrement();
            $table->addColumn('content_type', 'varchar', 50);
            $table->addColumn('content_id', 'int')->unsigned();
            $table->addColumn('user_id', 'int')->unsigned()->setDefault(0);
            $table->addColumn('message', 'text')->nullable();
            $table->addColumn('status', 'enum')->values(['pending', 'running', 'done', 'error'])->setDefault('pending');
            $table->addColumn('created_at', 'int')->unsigned();
            $table->addColumn('checked_at', 'int')->unsigned()->nullable();
            $table->addKey(['status'], 'idx_status');
        });
    }

    public function upgrade1000087Step1()
    {
        $this->schemaManager()->alterTable('xf_nero_spam_log', function (Alter $table) {
            $table->addColumn('username', 'varchar', 50)->setDefault('');
            $table->addColumn('content_url', 'varchar', 255)->nullable();
        });
    }

    public function upgrade1000093Step1()
    {
        $this->schemaManager()->alterTable('xf_nero_spam_log', function (Alter $table) {
            $table->addColumn('content_excerpt', 'varchar', 255)->nullable();
        });
    }

    public function upgrade1000100Step1()
    {
        // Older installs never got the 1.0.17/1.0.23 columns because those
        // upgrade steps were registered under the wrong version id. Add any
        // missing columns idempotently so logging works on every install.
        $schema = $this->schemaManager();

        $missing = [];
        foreach (['username', 'content_url', 'content_excerpt'] as $column) {
            if (!$schema->columnExists('xf_nero_spam_log', $column)) {
                $missing[] = $column;
            }
        }

        if (!$missing) {
            return;
        }

        $this->schemaManager()->alterTable('xf_nero_spam_log', function (Alter $table) use ($missing) {
            foreach ($missing as $column) {
                switch ($column) {
                    case 'username':
                        $table->addColumn('username', 'varchar', 50)->setDefault('');
                        break;
                    case 'content_url':
                        $table->addColumn('content_url', 'varchar', 255)->nullable();
                        break;
                    case 'content_excerpt':
                        $table->addColumn('content_excerpt', 'varchar', 255)->nullable();
                        break;
                }
            }
        });
    }

    public function upgrade1000101Step1()
    {
        $this->schemaManager()->createTable('xf_nerospam_activity', function (Create $table) {
            $table->addColumn('activity_id', 'int')->autoIncrement();
            $table->addColumn('operation', 'varchar', 50);
            $table->addColumn('content_type', 'varchar', 50);
            $table->addColumn('content_id', 'int')->unsigned();
            $table->addColumn('user_id', 'int')->unsigned()->setDefault(0);
            $table->addColumn('user_name', 'varchar', 100)->setDefault('');
            $table->addColumn('job_id', 'int')->unsigned()->nullable();
            $table->addColumn('job_type', 'varchar', 100)->nullable();
            $table->addColumn('status', 'enum')->values(['queued', 'processing', 'completed', 'failed', 'cancelled'])->setDefault('queued');
            $table->addColumn('started_at', 'int')->unsigned()->nullable();
            $table->addColumn('completed_at', 'int')->unsigned()->nullable();
            $table->addColumn('duration_ms', 'int')->unsigned()->nullable();
            $table->addColumn('tokens_in', 'int')->unsigned()->nullable();
            $table->addColumn('tokens_out', 'int')->unsigned()->nullable();
            $table->addColumn('model', 'varchar', 100)->nullable();
            $table->addColumn('error', 'text')->nullable();
            $table->addColumn('prompt_excerpt', 'varchar', 500)->nullable();
            $table->addColumn('response_excerpt', 'varchar', 500)->nullable();
            $table->addColumn('ip', 'varbinary', 16)->nullable();
            $table->addColumn('session_id', 'varchar', 64)->nullable();
            $table->addKey(['operation'], 'idx_operation');
            $table->addKey(['user_id'], 'idx_user');
            $table->addKey(['status'], 'idx_status');
            $table->addKey(['started_at'], 'idx_started');
            $table->addKey(['session_id'], 'idx_session');
        });
    }

    public function upgrade1000101Step2()
    {
        $this->schemaManager()->alterTable('xf_nerospam_log', function (Alter $table) {
            $table->addColumn('duration_ms', 'int')->unsigned()->nullable();
            $table->addColumn('tokens_in', 'int')->unsigned()->nullable();
            $table->addColumn('tokens_out', 'int')->unsigned()->nullable();
            $table->addColumn('model', 'varchar', 100)->nullable();
            $table->addColumn('session_id', 'varchar', 64)->nullable();
        });
    }

    public function uninstallStep1()
    {
        $this->schemaManager()->dropTable('xf_nero_spam_queue');
    }

    public function uninstallStep2()
    {
        $this->schemaManager()->dropTable('xf_nero_spam_log');
    }

    public function uninstallStep3()
    {
        $this->schemaManager()->alterTable('xf_thread', function (Alter $table) {
            $table->dropColumns(['nerospam_enabled', 'nerospam_ai_config']);
        });
    }

    public function uninstallStep4()
    {
        $this->schemaManager()->dropTable('xf_nerospam_activity');
    }
}