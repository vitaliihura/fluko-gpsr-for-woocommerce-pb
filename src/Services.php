<?php

declare(strict_types=1);

namespace Fluko\Gpsr;

use Fluko\Gpsr\Kernel\Admin\AdminUi;
use Fluko\Gpsr\Kernel\Admin\Diagnostics;
use Fluko\Gpsr\Kernel\Container;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Kernel;
use Fluko\Gpsr\Kernel\Log\DebugMode;
use Fluko\Gpsr\Kernel\Log\Logger;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\Privacy;
use Fluko\Gpsr\Kernel\PluginInfo;
use Fluko\Gpsr\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Every service of the plugin and the order modules start in. Adding a
 * feature means one factory here and one line in modules().
 */
final class Services
{
    public static function container(string $file): Container
    {
        $info = new PluginInfo(
            file: $file,
            version: VERSION,
            slug: 'fluko-gpsr-for-woocommerce',
            name: 'Fluko GPSR for WooCommerce',
            capability: 'manage_woocommerce',
            woo: true,
            settingsPage: Admin\SettingsPage::SLUG,
        );

        $c = new Container();

        Kernel::register($c, $info, logKeys: []);
        // The recall mailing uses buyer contacts; the policy text says on what basis.
        $c->set(Privacy::class, static fn() => new Privacy($info, static fn(): array => [
            __('If a product you bought turns out to be dangerous and is recalled, we use the name, email address and order details you gave us to tell you about the recall and what to do. We are required to do so by Article 35(1) of Regulation (EU) 2023/988 on general product safety, and we use these data for nothing else. A note in your order records when the notice was sent.', 'fluko-gpsr-for-woocommerce'),
        ]));

        $c->set(Infrastructure\Schema\Migrator::class, static fn(Container $c) => new Infrastructure\Schema\Migrator(
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\Directory\PartyPostType::class, static fn(Container $c) => new Infrastructure\Directory\PartyPostType(
            $c->get(Hooks::class),
        ));
        $c->set(Infrastructure\Directory\PartyRepository::class, static fn() => new Infrastructure\Directory\PartyRepository());
        $c->set(Infrastructure\Catalog\LayerStore::class, static fn() => new Infrastructure\Catalog\LayerStore());
        $c->set(Infrastructure\Catalog\TermChain::class, static fn() => new Infrastructure\Catalog\TermChain());
        $c->set(Infrastructure\Rules\RuleRepository::class, static fn() => new Infrastructure\Rules\RuleRepository());
        $c->set(Infrastructure\Rules\RuleMatcher::class, static fn(Container $c) => new Infrastructure\Rules\RuleMatcher(
            $c->get(Infrastructure\Rules\RuleRepository::class),
            $c->get(Infrastructure\Catalog\TermChain::class),
        ));
        $c->set(Infrastructure\Catalog\ProductSafety::class, static fn(Container $c) => new Infrastructure\Catalog\ProductSafety(
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Infrastructure\Catalog\TermChain::class),
            new Domain\Resolver(),
            new Domain\Completeness($c->get(Infrastructure\Directory\PartyRepository::class)),
            static fn(): bool => (bool) Admin\Settings::all()['name_as_type'],
            static fn(int $productId): array => $c->get(Infrastructure\Rules\RuleMatcher::class)->layers($productId),
            static fn(int $productId): int => Infrastructure\Marketplace\Sellers::of($productId),
        ));
        $c->set(Infrastructure\Index\CompletenessIndex::class, static fn(Container $c) => new Infrastructure\Index\CompletenessIndex(
            $c->get(Infrastructure\Catalog\ProductSafety::class),
        ));
        $c->set(Infrastructure\Index\Recount::class, static fn(Container $c) => new Infrastructure\Index\Recount(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\Index\IndexHooks::class, static fn(Container $c) => new Infrastructure\Index\IndexHooks(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
            $c->get(Infrastructure\Index\Recount::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Admin\Choices::class, static fn(Container $c) => new Admin\Choices(
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Admin\NoticesPanel::class, static fn() => new Admin\NoticesPanel());
        $c->set(Admin\DirectoryTab::class, static fn(Container $c) => new Admin\DirectoryTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Admin\SettingsTab::class, static fn(Container $c) => new Admin\SettingsTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Admin\Choices::class),
        ));
        $c->set(Admin\SettingsPage::class, static fn(Container $c) => new Admin\SettingsPage(
            $c->get(PluginInfo::class),
            $c->get(AdminUi::class),
            $c->get(SafeMode::class),
            $c->get(Diagnostics::class),
            $c->get(Admin\NoticesPanel::class),
            $c->get(Admin\DirectoryTab::class),
            $c->get(Admin\SettingsTab::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
            $c->get(Infrastructure\Index\Recount::class),
            $c->get(Admin\OverviewTab::class),
            $c->get(Admin\RulesTab::class),
            $c->get(Admin\ImportTab::class),
            $c->get(Admin\RecallsTab::class),
        ));
        $c->set(Infrastructure\Index\CatalogStats::class, static fn() => new Infrastructure\Index\CatalogStats());
        $c->set(Admin\OverviewTab::class, static fn(Container $c) => new Admin\OverviewTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Index\CatalogStats::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
            $c->get(Infrastructure\Index\Recount::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Admin\RulesTab::class, static fn(Container $c) => new Admin\RulesTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Rules\RuleRepository::class),
            $c->get(Admin\Choices::class),
            $c->get(Admin\PictogramPicker::class),
        ));
        $c->set(Infrastructure\Recalls\RecallRepository::class, static fn() => new Infrastructure\Recalls\RecallRepository());
        $c->set(Infrastructure\Recalls\AffectedOrders::class, static fn() => new Infrastructure\Recalls\AffectedOrders());
        $c->set(Frontend\RecallNotice::class, static fn(Container $c) => new Frontend\RecallNotice(
            $c->get(Frontend\TemplateLoader::class),
        ));
        $c->set(Infrastructure\Recalls\RecallMailer::class, static fn(Container $c) => new Infrastructure\Recalls\RecallMailer(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Recalls\RecallRepository::class),
            $c->get(Infrastructure\Recalls\AffectedOrders::class),
            $c->get(Frontend\RecallNotice::class),
        ));
        $c->set(Admin\RecallSheet::class, static fn(Container $c) => new Admin\RecallSheet(
            $c->get(Reports\PrintReport::class),
            $c->get(Infrastructure\Catalog\ProductSafety::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Admin\RecallsTab::class, static fn(Container $c) => new Admin\RecallsTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Recalls\RecallRepository::class),
            $c->get(Infrastructure\Recalls\AffectedOrders::class),
            $c->get(Infrastructure\Recalls\RecallMailer::class),
            $c->get(Frontend\RecallNotice::class),
            $c->get(Admin\RecallSheet::class),
        ));
        $c->set(Frontend\RecallStorefront::class, static fn(Container $c) => new Frontend\RecallStorefront(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Recalls\RecallRepository::class),
            $c->get(Frontend\RecallNotice::class),
            $c->get(Frontend\SafetyBlock::class),
        ));
        $c->set(Notifications\GapNotice::class, static fn(Container $c) => new Notifications\GapNotice(
            $c->get(PluginInfo::class),
            $c->get(Infrastructure\Index\CatalogStats::class),
        ));
        $c->set(Notifications\ScheduledCheck::class, static fn(Container $c) => new Notifications\ScheduledCheck(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Index\Recount::class),
            $c->get(Notifications\GapNotice::class),
        ));
        $c->set(Reports\ReportData::class, static fn(Container $c) => new Reports\ReportData(
            $c->get(Frontend\SafetySheet::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
        ));
        $c->set(Reports\CsvReport::class, static fn(Container $c) => new Reports\CsvReport(
            $c->get(Reports\ReportData::class),
        ));
        $c->set(Reports\PrintReport::class, static fn(Container $c) => new Reports\PrintReport(
            $c->get(PluginInfo::class),
            $c->get(Reports\ReportData::class),
        ));
        $c->set(Reports\ReportEndpoint::class, static fn(Container $c) => new Reports\ReportEndpoint(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Reports\CsvReport::class),
            $c->get(Reports\PrintReport::class),
        ));
        $c->set(Migration\CountryNames::class, static fn() => new Migration\CountryNames());
        $c->set(Migration\Transfer::class, static fn(Container $c) => new Migration\Transfer(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Infrastructure\Index\Recount::class),
            $c->get(Logger::class),
            [
                new Migration\Sources\Germanized($c->get(Migration\CountryNames::class)),
                new Migration\Sources\GermanMarket($c->get(Migration\CountryNames::class)),
                new Migration\Sources\WpDesk($c->get(Migration\CountryNames::class)),
                new Migration\Sources\Euverify($c->get(Migration\CountryNames::class)),
            ],
        ));
        $c->set(Infrastructure\Directory\DirectoryCsv::class, static fn(Container $c) => new Infrastructure\Directory\DirectoryCsv(
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Admin\ImportTab::class, static fn(Container $c) => new Admin\ImportTab(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Migration\Transfer::class),
            $c->get(Infrastructure\Directory\DirectoryCsv::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Infrastructure\WooCommerce\ProductCsv::class, static fn(Container $c) => new Infrastructure\WooCommerce\ProductCsv(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Admin\ProductPanel::class, static fn(Container $c) => new Admin\ProductPanel(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Infrastructure\Catalog\ProductSafety::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
            $c->get(Admin\Choices::class),
            $c->get(Admin\PictogramPicker::class),
            $c->get(Marketplace\SellerSave::class),
        ));
        $c->set(Admin\TermFields::class, static fn(Container $c) => new Admin\TermFields(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Admin\Choices::class),
            $c->get(Admin\PictogramPicker::class),
        ));
        $c->set(Admin\ProductList::class, static fn(Container $c) => new Admin\ProductList(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
            $c->get(Admin\Choices::class),
        ));
        $c->set(Frontend\TemplateLoader::class, static fn(Container $c) => new Frontend\TemplateLoader(
            $c->get(PluginInfo::class),
        ));
        $c->set(Frontend\Pictograms::class, static fn(Container $c) => new Frontend\Pictograms(
            $c->get(PluginInfo::class),
        ));
        $c->set(Admin\PictogramPicker::class, static fn(Container $c) => new Admin\PictogramPicker(
            $c->get(Frontend\Pictograms::class),
        ));
        $c->set(Frontend\SafetySheet::class, static fn(Container $c) => new Frontend\SafetySheet(
            $c->get(Infrastructure\Catalog\ProductSafety::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
            $c->get(Frontend\Pictograms::class),
        ));
        $c->set(Frontend\SafetyBlock::class, static fn(Container $c) => new Frontend\SafetyBlock(
            $c->get(PluginInfo::class),
            $c->get(Frontend\SafetySheet::class),
            $c->get(Frontend\TemplateLoader::class),
        ));
        $c->set(Frontend\Storefront::class, static fn(Container $c) => new Frontend\Storefront(
            $c->get(PluginInfo::class),
            $c->get(Hooks::class),
            $c->get(Frontend\SafetyBlock::class),
        ));
        $c->set(Infrastructure\Feeds\FeedValues::class, static fn(Container $c) => new Infrastructure\Feeds\FeedValues(
            $c->get(Frontend\SafetySheet::class),
        ));
        $c->set(Infrastructure\Feeds\FeedSources::class, static fn(Container $c) => new Infrastructure\Feeds\FeedSources(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Feeds\FeedValues::class),
        ));
        $c->set(Infrastructure\Feeds\GoogleFeed::class, static fn(Container $c) => new Infrastructure\Feeds\GoogleFeed(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Feeds\FeedValues::class),
        ));
        $c->set(Infrastructure\Feeds\FeedSync::class, static fn(Container $c) => new Infrastructure\Feeds\FeedSync(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Feeds\FeedValues::class),
        ));
        $c->set(Marketplace\SellerSave::class, static fn(Container $c) => new Marketplace\SellerSave(
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
        ));
        $c->set(Marketplace\SellerForm::class, static fn(Container $c) => new Marketplace\SellerForm(
            $c->get(PluginInfo::class),
            $c->get(Admin\Choices::class),
            $c->get(Admin\PictogramPicker::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
        ));
        $c->set(Marketplace\SellerPage::class, static fn(Container $c) => new Marketplace\SellerPage(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Catalog\LayerStore::class),
            $c->get(Infrastructure\Directory\PartyRepository::class),
            $c->get(Marketplace\SellerSave::class),
            $c->get(Marketplace\SellerForm::class),
            $c->get(Infrastructure\Index\CompletenessIndex::class),
        ));
        foreach ([Marketplace\Dokan::class, Marketplace\Wcfm::class, Marketplace\WcVendors::class] as $class) {
            $c->set($class, static fn(Container $c) => new $class(
                $c->get(Hooks::class),
                $c->get(Infrastructure\Catalog\LayerStore::class),
                $c->get(Infrastructure\Catalog\ProductSafety::class),
                $c->get(Marketplace\SellerForm::class),
                $c->get(Marketplace\SellerSave::class),
                $c->get(Marketplace\SellerPage::class),
            ));
        }
        $c->set(Marketplace\Rewrites::class, static fn(Container $c) => new Marketplace\Rewrites($c->get(Hooks::class)));
        $c->set(Infrastructure\WooCommerce\OrderBatch::class, static fn(Container $c) => new Infrastructure\WooCommerce\OrderBatch(
            $c->get(Hooks::class),
            $c->get(Infrastructure\Catalog\ProductSafety::class),
        ));
        $c->set(Frontend\GuaranteeNotes::class, static fn(Container $c) => new Frontend\GuaranteeNotes(
            $c->get(Hooks::class),
            $c->get(Frontend\SafetySheet::class),
        ));
        $c->set(Frontend\StructuredData::class, static fn(Container $c) => new Frontend\StructuredData(
            $c->get(Hooks::class),
            $c->get(Frontend\SafetySheet::class),
        ));
        $c->set(Api\ProductData::class, static fn(Container $c) => new Api\ProductData(
            $c->get(Hooks::class),
            $c->get(Frontend\SafetySheet::class),
        ));
        $c->set(Api\StatusController::class, static fn(Container $c) => new Api\StatusController(
            $c->get(PluginInfo::class),
            $c->get(SafeMode::class),
            $c->get(DebugMode::class),
            $c->get(Logger::class),
        ));
        $c->set(Infrastructure\WooCommerce\Compatibility::class, static fn(Container $c) => new Infrastructure\WooCommerce\Compatibility(
            $c->get(PluginInfo::class),
        ));

        return $c;
    }

    /**
     * @return list<class-string<Module>>
     */
    public static function modules(PluginInfo $info): array
    {
        return [
            ...Kernel::modules($info),
            Infrastructure\Schema\Migrator::class,
            Infrastructure\WooCommerce\Compatibility::class,
            Infrastructure\WooCommerce\ProductCsv::class,
            Infrastructure\WooCommerce\OrderBatch::class,
            Infrastructure\Feeds\FeedSources::class,
            Infrastructure\Feeds\GoogleFeed::class,
            Infrastructure\Feeds\FeedSync::class,
            Marketplace\SellerPage::class,
            Marketplace\Dokan::class,
            Marketplace\Wcfm::class,
            Marketplace\WcVendors::class,
            Marketplace\Rewrites::class,
            Infrastructure\Directory\PartyPostType::class,
            Infrastructure\Index\Recount::class,
            Infrastructure\Index\IndexHooks::class,
            Admin\SettingsPage::class,
            Admin\OverviewTab::class,
            Admin\DirectoryTab::class,
            Admin\RulesTab::class,
            Admin\ImportTab::class,
            Admin\RecallsTab::class,
            Admin\SettingsTab::class,
            Admin\ProductPanel::class,
            Admin\TermFields::class,
            Admin\ProductList::class,
            Api\StatusController::class,
            Frontend\Storefront::class,
            Frontend\GuaranteeNotes::class,
            Frontend\RecallStorefront::class,
            Infrastructure\Recalls\RecallMailer::class,
            Frontend\StructuredData::class,
            Api\ProductData::class,
            Notifications\ScheduledCheck::class,
            Reports\ReportEndpoint::class,
            Migration\Transfer::class,
        ];
    }
}
