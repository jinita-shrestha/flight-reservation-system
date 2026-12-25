# Flight Reservation System

A database-driven web application where customers search and reserve flights, and admins manage customers and seating grades. Built with Oracle, PL/SQL and PHP.

**Group project** for CMSC 4003/5043, University of Central Oklahoma (Spring 2025).

**My contribution:** coding and the Enhanced Entity-Relationship (EER) database design.

## The problem
An airline reservation system has to keep customers, routes, flights and bookings consistent. The project covers the database design, the business rules around booking, and a web interface with different access for admins and customers.

## Features
**Customers**
- Search flights by airline, flight number and date, with available seats shown
- Reserve one flight, or a connecting trip of up to three flights
- View their profile, reservations and a summary of their travel activity

**Admins**
- Add and search customers, with usernames generated automatically, and delete those without reservations
- Enter seating grades (0, 1 or 2) for reservations
- Look up any customer's reservations and Diamond status

A **hybrid** role has access to both sets of pages.

## Database design
| Table | Purpose |
|---|---|
| `app_users` | Admins, customers and hybrid users |
| `app_sessions` | Session records (in the schema; the web app uses PHP sessions) |
| `flight_route` | Airline and flight number |
| `flight` | A route on a specific date, with seat capacity |
| `flight_route_preceding` | Which routes can connect to which |
| `reservation` | Customer bookings and seating grades |

**Database logic**
- **View** `customer_reservation_summary`: total and upcoming reservations, average monthly flights and Diamond score per customer
- **Stored procedure** `sp_generate_customer_username`: builds a username from the customer's initials and the next number in sequence
- **Compound trigger** `trg_update_diamond_status`: recalculates Diamond status when a reservation is added or updated. A customer is Diamond when their average seating grade is 1 or higher

## Booking rules
- The flight must be today or later and have seats available
- A customer can't reserve the same flight twice (also enforced by a unique constraint)
- Flights in a multi-flight trip must be on the same date and follow an allowed route sequence, checked against `flight_route_preceding`

User input is passed to SQL through bind variables.

## Tools
Oracle Database, SQL, PL/SQL, PHP (OCI8), HTML/CSS

## Setup
1. Run `schema.sql` in Oracle to create the tables, view, procedure, trigger and sample data. "Does not exist" errors from the `DROP` lines are expected on the first run.
2. Enter your own Oracle username, password and connection string in `getDbConnection()` in `utility_functions.php`. Don't commit them.
3. Serve the folder from a PHP web server with the OCI8 extension enabled.
4. Open `login.html` and sign in with one of the sample users in `schema.sql`.

## Known limitations
This is a class project, not production software.
- Passwords are stored in plain text and should be hashed.
- Multi-flight bookings save each flight separately, so a failure partway through can leave a partial booking.
- The username generator expects a number after the initials, so new customers with the initials AA conflict with the sample user `AAADMIN1`.

## Files
- `schema.sql`: tables, view, procedure, trigger and sample data
- `utility_functions.php`: database connection, session and role checks
- `login.html`, `login_action.php`, `logout_action.php`: sign in and out
- `layout.php`: shared page layout and role-based menu
- `reserve_flights.php`, `customer_reservations.php`, `customer_info.php`: customer pages
- `admin_home.php`, `admin_manage_customers.php`, `admin_seating_grade.php`: admin pages
- `content_manage_users.php`, `content_change_password.php`: user management and password change
