# Database ER Diagram

This diagram is generated from `data/schema.sql`. PK = primary key; FK = database-enforced foreign key. [ER_DIAGRAM.png](ER_DIAGRAM.png) is rendered from the Mermaid source below.

```mermaid
erDiagram
    users {
        TEXT id PK
        TEXT name
        TEXT email
        TEXT password_hash
        TEXT residence
        TEXT bio
        TEXT created_at
        TEXT updated_at
    }
    listings {
        TEXT id PK
        TEXT owner_id FK
        TEXT name
        TEXT description
        REAL price
        TEXT category
        TEXT category_detail
        TEXT condition
        TEXT location
        TEXT status
        TEXT created_at
        TEXT updated_at
    }
    user_avatars {
        TEXT user_id PK, FK
        TEXT image
    }
    email_verifications {
        TEXT user_id PK, FK
        TEXT token_hash
        BIGINT sent_at
        BIGINT expires_at
        BIGINT email_verified_at
    }
    post_map_points {
        TEXT post_id PK
        TEXT post_type PK
        REAL pickup_lat
        REAL pickup_lng
        REAL dropoff_lat
        REAL dropoff_lng
    }
    listing_photos {
        INTEGER id PK
        TEXT listing_id FK
        INTEGER position
        TEXT photo
    }
    help_posts {
        TEXT id PK
        TEXT owner_id FK
        TEXT title
        TEXT type
        TEXT from_location
        TEXT to_location
        TEXT date
        TEXT time
        REAL offer
        TEXT details
        TEXT status
        TEXT created_at
        TEXT updated_at
    }
    help_post_photos {
        TEXT help_post_id PK, FK
        TEXT photo
    }
    post_estimates {
        TEXT post_id PK
        TEXT post_type PK
        REAL weight_lb
        INTEGER duration_minutes
    }
    conversations {
        TEXT id PK
        TEXT post_type
        TEXT listing_id FK
        TEXT help_post_id FK
        TEXT post_title
        TEXT owner_id FK
        TEXT responder_id FK
        TEXT pickup_location
        TEXT dropoff_location
        TEXT created_at
        TEXT updated_at
    }
    messages {
        TEXT id PK
        TEXT conversation_id FK
        TEXT sender_id FK
        TEXT body
        TEXT created_at
    }
    mover_ratings {
        TEXT conversation_id PK, FK
        TEXT customer_id FK
        TEXT mover_id FK
        INTEGER stars
        TEXT created_at
    }
    reservations {
        TEXT id PK
        TEXT listing_id FK
        TEXT listing_name
        TEXT seller_id FK
        TEXT buyer_id FK
        TEXT status
        TEXT created_at
        TEXT updated_at
    }
    seller_ratings {
        TEXT reservation_id PK, FK
        TEXT seller_id FK
        TEXT buyer_id FK
        INTEGER stars
        TEXT created_at
    }
    users ||--o{ listings : "owner_id"
    users ||--o| user_avatars : "user_id"
    users ||--o| email_verifications : "user_id"
    listings ||--o{ listing_photos : "listing_id"
    users ||--o{ help_posts : "owner_id"
    help_posts ||--o| help_post_photos : "help_post_id"
    users ||--o{ conversations : "responder_id"
    users ||--o{ conversations : "owner_id"
    help_posts o|--o{ conversations : "help_post_id"
    listings o|--o{ conversations : "listing_id"
    users ||--o{ messages : "sender_id"
    conversations ||--o{ messages : "conversation_id"
    users ||--o{ mover_ratings : "mover_id"
    users ||--o{ mover_ratings : "customer_id"
    conversations ||--o| mover_ratings : "conversation_id"
    users ||--o{ reservations : "buyer_id"
    users ||--o{ reservations : "seller_id"
    listings o|--o{ reservations : "listing_id"
    users ||--o{ seller_ratings : "buyer_id"
    users ||--o{ seller_ratings : "seller_id"
    reservations ||--o| seller_ratings : "reservation_id"
```

`post_map_points` and `post_estimates` use a `(post_id, post_type)` pair to refer to either a listing or a help post; the schema does not enforce those polymorphic references with foreign keys.

The partial unique index on `reservations.listing_id` permits at most one active reservation per listing. A completed reservation can have at most one seller rating.
