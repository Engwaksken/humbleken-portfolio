import '../../../core/router/routes.dart';
import '../../../core/utils/json.dart';
import '../../tickets/data/ticket_models.dart';

/// A status staff can choose, as the API names it.
typedef StatusOption = ({String value, String label});

const enquiryStatuses = <StatusOption>[
  (value: 'new', label: 'New'),
  (value: 'in_progress', label: 'In progress'),
  (value: 'closed', label: 'Closed'),
];

const bookingStatuses = <StatusOption>[
  (value: 'new', label: 'New'),
  (value: 'contacted', label: 'Contacted'),
  (value: 'confirmed', label: 'Confirmed'),
  (value: 'completed', label: 'Completed'),
  (value: 'declined', label: 'Declined'),
];

const ticketStatuses = <StatusOption>[
  (value: 'open', label: 'Open'),
  (value: 'answered', label: 'Answered'),
  (value: 'closed', label: 'Closed'),
];

const contentStatuses = <StatusOption>[(value: 'draft', label: 'Drafts'), (value: 'published', label: 'Published')];

enum ContentType {
  articles('Articles', 'article', Routes.staffArticles),
  projects('Projects', 'project', Routes.staffProjects);

  const ContentType(this.label, this.singular, this.route);

  final String label;
  final String singular;
  final String route;
}

/// What is waiting. A part is null when the role cannot use it.
class StaffOverview {
  const StaffOverview({this.requests, this.content});

  final RequestCounts? requests;
  final ContentCounts? content;

  factory StaffOverview.fromJson(Json json) {
    final requests = asMapOrNull(json['requests']);
    final content = asMapOrNull(json['content']);
    return StaffOverview(
      requests: requests == null ? null : RequestCounts.fromJson(requests),
      content: content == null ? null : ContentCounts.fromJson(content),
    );
  }
}

class RequestCounts {
  const RequestCounts({
    required this.newEnquiries,
    required this.newBookings,
    required this.openTickets,
    this.upcoming = const [],
  });

  final int newEnquiries;
  final int newBookings;
  final int openTickets;

  /// The next confirmed appointments, soonest first.
  final List<StaffBooking> upcoming;

  int get newRequests => newEnquiries + newBookings;

  factory RequestCounts.fromJson(Json json) => RequestCounts(
    newEnquiries: asInt(json['new_enquiries']),
    newBookings: asInt(json['new_bookings']),
    openTickets: asInt(json['open_tickets']),
    upcoming: asList(json['upcoming_bookings'], StaffBooking.fromJson),
  );
}

class ContentCounts {
  const ContentCounts({
    required this.draftArticles,
    required this.publishedArticles,
    required this.draftProjects,
    required this.publishedProjects,
  });

  final int draftArticles;
  final int publishedArticles;
  final int draftProjects;
  final int publishedProjects;

  factory ContentCounts.fromJson(Json json) => ContentCounts(
    draftArticles: asInt(json['draft_articles']),
    publishedArticles: asInt(json['published_articles']),
    draftProjects: asInt(json['draft_projects']),
    publishedProjects: asInt(json['published_projects']),
  );
}

class StaffEnquiry {
  const StaffEnquiry({
    required this.id,
    required this.name,
    required this.email,
    required this.message,
    required this.status,
    required this.statusLabel,
    this.phone,
    this.service,
    this.createdAt,
  });

  final int id;
  final String name;
  final String email;
  final String? phone;
  final String? service;
  final String message;
  final String status;
  final String statusLabel;
  final DateTime? createdAt;

  factory StaffEnquiry.fromJson(Json json) => StaffEnquiry(
    id: asInt(json['id']),
    name: asString(json['name']),
    email: asString(json['email']),
    phone: asStringOrNull(json['phone']),
    service: asStringOrNull(json['service']),
    message: asString(json['message']),
    status: asString(json['status']),
    statusLabel: asString(json['status_label']),
    createdAt: asDateTime(json['created_at']),
  );
}

class StaffBooking {
  const StaffBooking({
    required this.id,
    required this.reference,
    required this.name,
    required this.email,
    required this.status,
    required this.statusLabel,
    this.phone,
    this.service,
    this.message,
    this.preferredAt,
    this.customerNote,
    this.createdAt,
  });

  final int id;
  final String reference;
  final String name;
  final String email;
  final String? phone;
  final String? service;
  final String? message;
  final DateTime? preferredAt;
  final String status;
  final String statusLabel;
  final String? customerNote;
  final DateTime? createdAt;

  factory StaffBooking.fromJson(Json json) => StaffBooking(
    id: asInt(json['id']),
    reference: asString(json['reference']),
    name: asString(json['name']),
    email: asString(json['email']),
    phone: asStringOrNull(json['phone']),
    service: asStringOrNull(json['service']),
    message: asStringOrNull(json['message']),
    preferredAt: asDateTime(json['preferred_at']),
    status: asString(json['status']),
    statusLabel: asString(json['status_label']),
    customerNote: asStringOrNull(json['customer_note']),
    createdAt: asDateTime(json['created_at']),
  );
}

/// Any customer's ticket. In a list, [ticket] has no replies.
class StaffTicket {
  const StaffTicket({required this.ticket, required this.customerName, required this.customerEmail});

  final TicketDetail ticket;
  final String customerName;
  final String customerEmail;

  factory StaffTicket.fromJson(Json json) {
    final customer = asMap(json['customer']);
    return StaffTicket(
      ticket: TicketDetail.fromJson(json),
      customerName: asString(customer['name'], 'Deleted user'),
      customerEmail: asString(customer['email']),
    );
  }
}

/// An article or project, whether or not it is on the website.
class StaffContent {
  const StaffContent({
    required this.id,
    required this.title,
    required this.status,
    required this.statusLabel,
    required this.isLive,
    this.summary,
    this.publishedAt,
    this.updatedAt,
    this.bodyMarkdown = '',
  });

  final int id;
  final String title;
  final String? summary;
  final String status;

  /// "Draft", "Published" or "Scheduled".
  final String statusLabel;

  /// Visible on the website now. False for drafts and scheduled items.
  final bool isLive;
  final DateTime? publishedAt;
  final DateTime? updatedAt;

  /// Only sent for a single item, not in lists.
  final String bodyMarkdown;

  bool get isDraft => status == 'draft';

  factory StaffContent.fromJson(Json json) => StaffContent(
    id: asInt(json['id']),
    title: asString(json['title']),
    summary: asStringOrNull(json['summary']),
    status: asString(json['status']),
    statusLabel: asString(json['status_label']),
    isLive: asBool(json['is_live']),
    publishedAt: asDateTime(json['published_at']),
    updatedAt: asDateTime(json['updated_at']),
    bodyMarkdown: asString(json['body_markdown']),
  );
}
