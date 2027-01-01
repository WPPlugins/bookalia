<?php
/**
 * The one place REST routes are registered.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks rest_api_init once and registers every core controller.
 * Modules add theirs with the bookalia_rest_controllers filter.
 */
final class Routes {

	/**
	 * Hook into rest_api_init.
	 *
	 * @return void
	 */
	public static function register(): void {
		// Full access includes every area capability, for the permission checks below.
		\Bookalia\Core\Capabilities::register();
		if ( ! has_action( 'rest_api_init', array( self::class, 'register_routes' ) ) ) {
			add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		}
	}

	/**
	 * Core controllers.
	 *
	 * @return Controller[]
	 */
	public static function controllers(): array {
		$controllers = array(
			new SettingsController(),
			new NextStepsController(),
			new BusinessLocationController(),
			new PagesController(),
			new AvailabilityController(),
			new ServicesController(),
			new CategoriesController(),
			...( \Bookalia\Core\Plugin::instance()->modules()->is_enabled( 'service_extras' ) ? array( new ExtrasController() ) : array() ),
			new MyScheduleController(),
			new CustomersController(),
			new CustomerMergeController(),
			new BookingsController(),
			new CheckInController(),
			new NotificationsController(),
			new PublicBookingController(),
			new PortalController(),
			new PaymentSettingsController(),
			new FormFieldsController(),
			new DashboardController(),
			new AlertsController(),
			new SearchController(),
			new AssistantController(),
			new FormSettingsController(),
			new OptionsController(),
			new AppearanceController(),
			new ModulesController(),
			new PaymentsController(),
			new IndustryController(),
			new CalendarsController(),
			new TextsController(),
			new ShareController(),
			new LinkPageController(),
			new PushController(),
			new CustomerPushController(),
			new SupportController(),
			new VersionController(),
			new GeoController(),
			new ExportController(),
		);

		/**
		 * Filter the REST controllers. Modules that are on add theirs here.
		 *
		 * @param Controller[] $controllers Controllers.
		 */
		return (array) apply_filters( 'bookalia_rest_controllers', $controllers );
	}

	/**
	 * Register every controller's routes.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		foreach ( self::controllers() as $controller ) {
			if ( $controller instanceof Controller ) {
				$controller->register_routes();
			}
		}
	}
}
