-- ===================================================
-- DROP Existing Objects
-- ===================================================
BEGIN
  EXECUTE IMMEDIATE 'DROP TABLE flight_route_preceding CASCADE CONSTRAINTS';
EXCEPTION WHEN OTHERS THEN NULL;
END;
/
BEGIN
  EXECUTE IMMEDIATE 'DROP TABLE reservation CASCADE CONSTRAINTS';
EXCEPTION WHEN OTHERS THEN NULL;
END;
/
BEGIN
  EXECUTE IMMEDIATE 'DROP TABLE flight CASCADE CONSTRAINTS';
EXCEPTION WHEN OTHERS THEN NULL;
END;
/
BEGIN
  EXECUTE IMMEDIATE 'DROP TABLE flight_route CASCADE CONSTRAINTS';
EXCEPTION WHEN OTHERS THEN NULL;
END;
/
BEGIN
  EXECUTE IMMEDIATE 'DROP TABLE app_sessions CASCADE CONSTRAINTS';
EXCEPTION WHEN OTHERS THEN NULL;
END;
/
BEGIN
  EXECUTE IMMEDIATE 'DROP TABLE app_users CASCADE CONSTRAINTS';
EXCEPTION WHEN OTHERS THEN NULL;
END;
/
DROP VIEW customer_reservation_summary;
DROP PROCEDURE sp_generate_customer_username;
DROP TRIGGER trg_update_diamond_status;
/

-- ===================================================
-- 1. APP_USERS Table (User Management)
-- ===================================================
CREATE TABLE app_users (
  username VARCHAR2(10) PRIMARY KEY,
  password VARCHAR2(255) NOT NULL,
  first_name VARCHAR2(50) NOT NULL,
  last_name VARCHAR2(50) NOT NULL,
  phone VARCHAR2(20),
  user_role VARCHAR2(10) CHECK (user_role IN ('admin','regular','hybrid')) NOT NULL,
  start_date DATE,            -- For admin users
  registration_date DATE,     -- For regular users
  customer_type VARCHAR2(10) CHECK (customer_type IN ('domestic','foreign')),  -- Only for customers
  state_or_country CHAR(2),   -- Two-letter state (domestic) or country (foreign)
  diamond_status NUMBER(1) DEFAULT 0  -- 1 = Diamond Customer; 0 = otherwise
);

-- ===================================================
-- 2. APP_SESSIONS Table (Session Management)
-- ===================================================
CREATE TABLE app_sessions (
  session_id VARCHAR2(255) PRIMARY KEY,
  username VARCHAR2(10) NOT NULL,
  session_date DATE NOT NULL,
  CONSTRAINT fk_session_user FOREIGN KEY (username)
    REFERENCES app_users(username) ON DELETE CASCADE
);

-- ===================================================
-- 3. FLIGHT_ROUTE Table
-- ===================================================
CREATE TABLE flight_route (
  route_id NUMBER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  airline_name CHAR(2) NOT NULL,
  flight_number VARCHAR2(4) NOT NULL,
  start_date DATE NOT NULL,
  CONSTRAINT unique_route UNIQUE (airline_name, flight_number)
);

-- ===================================================
-- 4. FLIGHT Table
-- ===================================================
CREATE TABLE flight (
  flight_id NUMBER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  route_id NUMBER NOT NULL,
  flight_date DATE NOT NULL,
  capacity NUMBER NOT NULL,
  CONSTRAINT fk_flight_route FOREIGN KEY (route_id)
    REFERENCES flight_route(route_id)
);

-- ===================================================
-- 5. FLIGHT_ROUTE_PRECEDING Table
-- ===================================================
CREATE TABLE flight_route_preceding (
  flight_route_id NUMBER NOT NULL,
  preceding_route_id NUMBER NOT NULL,
  CONSTRAINT pk_flight_route_preceding PRIMARY KEY (flight_route_id, preceding_route_id),
  CONSTRAINT fk_frp_route FOREIGN KEY (flight_route_id)
    REFERENCES flight_route(route_id),
  CONSTRAINT fk_frp_preceding FOREIGN KEY (preceding_route_id)
    REFERENCES flight_route(route_id)
);

-- ===================================================
-- 6. RESERVATION Table
-- ===================================================
CREATE TABLE reservation (
  reservation_id NUMBER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  customer_username VARCHAR2(10) NOT NULL,
  flight_id NUMBER NOT NULL,
  seating_grade NUMBER(1) DEFAULT 0,
  CONSTRAINT fk_reservation_user FOREIGN KEY (customer_username)
    REFERENCES app_users(username),
  CONSTRAINT fk_reservation_flight FOREIGN KEY (flight_id)
    REFERENCES flight(flight_id),
  CONSTRAINT unique_customer_flight UNIQUE (customer_username, flight_id)
);

-- ===================================================
-- 7. VIEW: CUSTOMER_RESERVATION_SUMMARY
-- ===================================================
CREATE OR REPLACE VIEW customer_reservation_summary AS
SELECT 
    u.username,
    COUNT(r.reservation_id) AS total_reservations,
    SUM(CASE WHEN f.flight_date >= TRUNC(SYSDATE) THEN 1 ELSE 0 END) AS upcoming_reservations,
    (
      SELECT COUNT(*) 
      FROM reservation r2 
      INNER JOIN flight f2 ON r2.flight_id = f2.flight_id
      WHERE r2.customer_username = u.username 
        AND f2.flight_date BETWEEN ADD_MONTHS(TRUNC(SYSDATE), -11) AND TRUNC(SYSDATE)
    ) / 12 AS avg_monthly_flights,
    CASE 
       WHEN COUNT(r.reservation_id) > 0 
         THEN NVL(SUM(r.seating_grade) / COUNT(r.reservation_id), 0)
         ELSE 0 
    END AS diamond_score
FROM app_users u
LEFT JOIN reservation r ON u.username = r.customer_username
LEFT JOIN flight f ON r.flight_id = f.flight_id
WHERE u.user_role IN ('regular','hybrid')
GROUP BY u.username;
/

-- ===================================================
-- 8. STORED PROCEDURE: SP_GENERATE_CUSTOMER_USERNAME
-- ===================================================
-- Updated to lock the entire app_users table rather than using FOR UPDATE in an aggregate.
CREATE OR REPLACE PROCEDURE sp_generate_customer_username(
    in_first_name IN VARCHAR2,
    in_last_name IN VARCHAR2,
    out_username OUT VARCHAR2
) AS
    initials VARCHAR2(2);
    max_seq NUMBER;
    new_seq NUMBER;
BEGIN
    initials := UPPER(SUBSTR(in_first_name, 1, 1)) || UPPER(SUBSTR(in_last_name, 1, 1));
    
    -- Lock the app_users table in ROW EXCLUSIVE mode to ensure concurrency control.
    LOCK TABLE app_users IN ROW EXCLUSIVE MODE;
    
    SELECT NVL(MAX(TO_NUMBER(SUBSTR(username, 3))), 999)
    INTO max_seq
    FROM app_users
    WHERE username LIKE (initials || '%');
    
    new_seq := max_seq + 1;
    out_username := initials || TO_CHAR(new_seq);
    
EXCEPTION
    WHEN OTHERS THEN
      RAISE;
END;
/

-- ===================================================
-- 9. COMPOUND TRIGGER: TRG_UPDATE_DIAMOND_STATUS
-- ===================================================


CREATE OR REPLACE TRIGGER trg_update_diamond_status
FOR INSERT OR UPDATE ON reservation
COMPOUND TRIGGER

  -- ? Declare everything here at the top
  TYPE UsernameSet IS TABLE OF app_users.username%TYPE INDEX BY VARCHAR2(10);
  g_usernames UsernameSet;
  uname VARCHAR2(10);

AFTER EACH ROW IS
BEGIN
  g_usernames(:NEW.customer_username) := :NEW.customer_username;
END AFTER EACH ROW;

AFTER STATEMENT IS
BEGIN
  uname := g_usernames.FIRST;
  WHILE uname IS NOT NULL LOOP
    UPDATE app_users
    SET diamond_status = (
      SELECT CASE
               WHEN COUNT(*) = 0 THEN 0
               WHEN NVL(SUM(seating_grade), 0) / COUNT(*) >= 1 THEN 1
               ELSE 0
             END
      FROM reservation
      WHERE customer_username = uname
    )
    WHERE username = uname;

    uname := g_usernames.NEXT(uname); -- Move to next username
  END LOOP;
END AFTER STATEMENT;

END;
/



-- ===================================================
-- INSERT TEST DATA
-- ===================================================
-- Insert sample users: admin, regular, and hybrid.
INSERT INTO app_users (username, password, first_name, last_name, phone, user_role, start_date)
VALUES ('AAADMIN1', 'adminpass', 'Alice', 'Admin', '555-1234', 'admin', TRUNC(SYSDATE));

INSERT INTO app_users (username, password, first_name, last_name, phone, user_role, registration_date, customer_type, state_or_country)
VALUES ('BR1001', 'userpass', 'Bob', 'Regular', '555-2345', 'regular', TRUNC(SYSDATE)-30, 'domestic', 'NY');

INSERT INTO app_users (username, password, first_name, last_name, phone, user_role, registration_date, customer_type, state_or_country)
VALUES ('CJ1002', 'hybridpass', 'Carol', 'Hybrid', '555-3456', 'hybrid', TRUNC(SYSDATE)-15, 'foreign', 'UK');

-- Insert sample session for testing login.
INSERT INTO app_sessions (session_id, username, session_date)
VALUES ('sess1', 'AAADMIN1', TRUNC(SYSDATE));

-- Insert sample flight routes.
INSERT INTO flight_route (airline_name, flight_number, start_date)
VALUES ('AA', '101', TRUNC(SYSDATE)-60);

INSERT INTO flight_route (airline_name, flight_number, start_date)
VALUES ('BB', '202', TRUNC(SYSDATE)-45);

-- Insert sample flights (assuming flight_route IDs generated as 1 and 2).
INSERT INTO flight (route_id, flight_date, capacity)
VALUES (1, TRUNC(SYSDATE)+10, 150);

INSERT INTO flight (route_id, flight_date, capacity)
VALUES (2, TRUNC(SYSDATE)+5, 120);

-- Insert sample preceding relationship (assume flight_route 1 can precede flight_route 2).
INSERT INTO flight_route_preceding (flight_route_id, preceding_route_id)
VALUES (2, 1);

-- Insert sample reservations for testing.
INSERT INTO reservation (customer_username, flight_id, seating_grade)
VALUES ('BR1001', 1, 1);

INSERT INTO reservation (customer_username, flight_id, seating_grade)
VALUES ('CJ1002', 2, 0);

COMMIT;
