/// Route paths in one place.
abstract final class Routes {
  static const home = '/home';
  static const services = '/services';
  static const explore = '/explore';
  static const work = '/work';
  static const articles = '/articles';
  static const account = '/account';

  static const approach = '/approach';
  static const booking = '/booking';
  static const contact = '/contact';
  static const assistant = '/assistant';
  static const privacy = '/privacy';

  static const register = '/account/register';
  static const forgotPassword = '/account/forgot-password';
  static const newTicket = '/account/tickets/new';

  // Staff area. Phone notifications from the server also use these paths.
  static const staff = '/staff';
  static const staffEnquiries = '/staff/enquiries';
  static const staffBookings = '/staff/bookings';
  static const staffTickets = '/staff/tickets';
  static const staffArticles = '/staff/articles';
  static const staffProjects = '/staff/projects';

  /// The feed on one filter: `article`, `project`, `saved` or `all`.
  static String exploreFor(String filter) => '$explore?show=$filter';
  static String service(String slug) => '$services/${Uri.encodeComponent(slug)}';
  static String project(String slug) => '$work/${Uri.encodeComponent(slug)}';
  static String article(String slug) => '$articles/${Uri.encodeComponent(slug)}';
  static String ticket(int id) => '$account/tickets/$id';
  static String bookingFor(int? serviceId) => serviceId == null ? booking : '$booking?service=$serviceId';
}
