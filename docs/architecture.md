# GraphQL 引擎架构文档

## 一、架构图（组件层次）

```mermaid
graph TB
    subgraph "HTTP 入口层"
        CTRL[GraphQLController<br/>POST /graphql]
    end

    subgraph "引擎层 Engine"
        ENGINE[GraphQLEngine]
        CONFIG[EngineConfig<br/>autoWire + 链式 setter]
        SCANNER[ClassScanner<br/>扫描注解自动发现]
    end

    subgraph "驱动层 Driver"
        DRIVER[Driver<br/>组装核心服务]
        TREG[TypeRegistry<br/>类型注册表]
        TRES[TypeResolver<br/>分类+注册入口]
        MAPPER[PhpTypeMapper<br/>PHP类型→GraphQL类型]
        RFC[RootFieldConverter<br/>根字段转换器]
    end

    subgraph "转换器层 Converter"
        TCF[TypeConverterFactory]
        OTC[ObjectTypeConverter]
        ITC[InputTypeConverter]
        ETC[EnumTypeConverter]
        IFC[InterfaceTypeConverter]
        UTC[UnionTypeConverter]
    end

    subgraph "执行器层 Executor"
        EXEC[Executor<br/>查询执行]
        ECTX[ExecutionContext<br/>查询级上下文]
        FCTX[FieldExecutionContext<br/>字段级上下文]
        FMP[FieldMiddlewarePipeline<br/>字段中间件管道]
    end

    subgraph "中间件层 Middleware"
        MP[MiddlewarePipeline<br/>查询中间件管道]

        subgraph "查询级 Builtins"
            LM[LoggingMiddleware]
            RL[RateLimitMiddleware]
            VM[ValidationMiddleware]
            CM[CacheMiddleware]
        end

        subgraph "字段级 Builtins"
            FSM[FieldSecurityMiddleware<br/>消费 #[Guard]]
            FVM[FieldValidationMiddleware<br/>消费 #[Validation]]
            FCM[FieldCacheMiddleware<br/>消费 #[Cache]]
        end
    end

    subgraph "分页层 Pagination"
        PT[PaginationType<br/>Offset 分页]
        SPT[SimplePaginationType<br/>Simple 分页]
        CB[ConnectionBuilder<br/>Cursor 分页]
        PH[PaginationHelper<br/>便捷方法]
    end

    subgraph "注解层 Annotation"
        Q[#[Query]]
        M[#[Mutation]]
        G[#[Guard]]
        P[#[Paginate]]
        QM[#[QueryMiddleware]]
        FMW[#[FieldMiddleware]]
        T[#[Type]]
        F[#[Field]]
        A[#[Arg]]
    end

    subgraph "契约层 Contract"
        GI[GuardInterface]
        CI[CacheInterface]
        LI[LoggerInterface]
        VI[ValidatorInterface]
        CoI[ContainerInterface]
        RI[RateLimiterInterface]
        EI[EventDispatcherInterface]
    end

    subgraph "适配层 graphql-hyperf"
        CP[ConfigProvider<br/>6 契约绑定]
        HC[HyperfCache]
        HCo[HyperfContainer]
        HL[HyperfLogger]
        HV[HyperfValidator]
        HR[HyperfRateLimiter]
        HE[HyperfEventDispatcher]
    end

    CTRL --> ENGINE
    ENGINE --> CONFIG
    ENGINE --> SCANNER
    ENGINE --> DRIVER
    ENGINE --> EXEC
    ENGINE --> MP

    DRIVER --> TREG
    DRIVER --> TRES
    DRIVER --> MAPPER
    DRIVER --> RFC

    RFC --> TCF
    RFC --> MAPPER
    RFC --> PT
    TCF --> OTC & ITC & ETC & IFC & UTC

    TRES --> TREG
    TRES --> TCF

    EXEC --> MP
    EXEC --> FMP

    MP --> LM & RL & VM & CM
    FMP --> FSM & FVM & FCM

    FSM --> GI
    FCM --> CI
    FVM --> VI
    LM --> LI
    RL --> RI

    P --> PT & SPT & CB
    G --> FSM

    CP --> HC & HCo & HL & HV & HR & HE
    HC -.-> CI
    HCo -.-> CoI
    HL -.-> LI
    HV -.-> VI
    HR -.-> RI
    HE -.-> EI
```

---

## 二、时序图：查询执行全流程

```mermaid
sequenceDiagram
    participant C as Client
    participant CTRL as GraphQLController
    participant AM as AuthManager
    participant AC as AuthContext
    participant ENG as GraphQLEngine
    participant EXEC as Executor
    participant QMP as 查询中间件管道
    participant FMP as 字段中间件管道
    participant R as Resolver
    participant G as GuardInterface

    C->>CTRL: POST /graphql {query, variables}
    CTRL->>AM: decodeToken(Bearer token)
    AM-->>CTRL: userId
    CTRL->>AC: setUserId(userId)
    CTRL->>ENG: execute(query, variables, context)

    ENG->>EXEC: execute(query, rootValue, context, variables)

    Note over EXEC: 查询级中间件管道
    EXEC->>QMP: LoggingMiddleware.handle
    QMP->>QMP: RateLimitMiddleware.handle
    QMP->>QMP: ValidationMiddleware.handle
    QMP->>QMP: CacheMiddleware.handle
    QMP->>QMP: [QueryMiddleware 注解类]

    Note over QMP: webonyx GraphQL::executeQuery
    QMP->>FMP: 每个字段解析

    Note over FMP: 字段级中间件管道
    FMP->>FMP: FieldSecurityMiddleware.handleField
    FMP->>G: check(abilities)

    alt 无 #[Guard]
        FMP->>R: 直接 invoke
    else #[Guard] 无参数
        G-->>FMP: true (已登录)
        FMP->>R: invoke
    else #[Guard(['perm'])]
        G-->>FMP: true/false
        alt false
            FMP-->>C: Error('Unauthorized')
        else
            FMP->>R: invoke
        end
    end

    FMP->>FMP: FieldValidationMiddleware.handleField
    FMP->>FMP: FieldCacheMiddleware.handleField

    FMP->>R: resolver->method(args)

    alt 返回 Paginator + #[Paginate]
        R-->>FMP: LengthAwarePaginator
        FMP->>FMP: 映射 items → DTO 实体
        FMP->>FMP: PaginationType::build()
        FMP-->>EXEC: {items, total, per_page, ...}
    else 返回普通值
        R-->>FMP: result
        FMP-->>EXEC: result
    end

    EXEC-->>ENG: ExecutionResult
    ENG-->>CTRL: {data, errors}
    CTRL-->>C: JSON Response
```

---

## 三、时序图：Schema 构建（启动时一次）

```mermaid
sequenceDiagram
    participant CP as ConfigProvider
    participant ENG as GraphQLEngine
    participant SC as ClassScanner
    participant DRV as Driver
    participant RFC as RootFieldConverter
    participant TR as TypeResolver
    participant TCF as TypeConverterFactory
    participant TRG as TypeRegistry

    CP->>ENG: new GraphQLEngine(EngineConfig)

    Note over ENG: 1. 发现中间件
    ENG->>SC: scanQueryMiddlewares(scanPaths)
    SC-->>ENG: {FieldCountMiddleware:10, BodyHash:20, ...}
    ENG->>SC: scanFieldMiddlewares(scanPaths)
    SC-->>ENG: {自定义字段中间件}

    Note over ENG: 2. 构建查询中间件管道
    ENG->>ENG: initMiddlewarePipeline()
    Note over ENG: Logging → RateLimit → Validation → Cache<br/>→ config.middlewares → discovered

    Note over ENG: 3. 构建字段中间件管道
    ENG->>ENG: buildFieldPipeline(cache)
    Note over ENG: FieldSecurity → FieldValidation → FieldCache<br/>→ config.fieldMiddlewares → discovered

    Note over ENG: 4. 构建 Schema
    ENG->>DRV: new Driver(container, fieldPipeline)
    ENG->>DRV: buildSchema(resolvers, types, scanPaths)

    DRV->>SC: scanPaths(scanPaths)
    SC-->>DRV: {types: [...], resolvers: [...]}

    DRV->>TR: register(每个 explicit type)

    DRV->>RFC: buildQueryType(allResolvers)
    loop 每个 Resolver 类
        loop 每个 #[Query] 方法
            RFC->>RFC: buildArgs(method)
            RFC->>RFC: mapReturnType(method)

            alt 有 #[Paginate]
                RFC->>RFC: buildPaginateType(paginate)
                Note over RFC: fn() → PaginationType::type(nodeType)
                RFC->>RFC: mergePaginateArgs(args, paginate)
            end

            RFC->>RFC: buildResolver(class, method)
            Note over RFC: 读取 #[Guard] 类级+方法级<br/>读取 #[Paginate] → Paginator 包装<br/>组装 FieldExecutionContext
        end
    end

    DRV->>RFC: buildMutationType(allResolvers)
    Note over DRV: 同上，扫描 #[Mutation]

    DRV->>TRG: set('Query', fn() => queryType)
    DRV->>TRG: set('Mutation', fn() => mutationType)
    DRV-->>ENG: Schema(typeLoader, directives)

    Note over ENG: 5. 构建 Executor
    ENG->>ENG: initExecutor()
    Note over ENG: new Executor(schema, pipeline, ...)

    Note over TR: 类型注册流程
    TR->>TR: resolve(className) → TypeKind
    TR->>TRG: mapClassName(className, typeName)
    TR->>TCF: create(kind, container)
    TCF-->>TR: TypeConverter (Object/Input/Enum/Interface/Union)
    TR->>TRG: set(typeName, fn() => converter.convert())
```

---

## 四、UML 类图：核心类关系

```mermaid
classDiagram
    class GraphQLEngine {
        -EngineConfig $config
        -Driver $driver
        -Schema $schema
        -MiddlewarePipeline $middlewarePipeline
        -Executor $executor
        +execute(query, variables, opName, context) array
        -discoverMiddlewares() void
        -initMiddlewarePipeline() MiddlewarePipeline
        -initSchema() Schema
        -initExecutor() Executor
        -buildFieldPipeline(cache) FieldMiddlewarePipeline
    }

    class EngineConfig {
        +array $sources
        +array $scanPaths
        +array $middlewares
        +array $fieldMiddlewares
        +ContainerInterface $container
        +CacheInterface $cache
        +LoggerInterface $logger
        +autoWire(container) EngineConfig
    }

    class Driver {
        +buildSchema(resolvers, types, scanPaths) Schema
        -discover(scanPaths) array
    }

    class ClassScanner {
        +scanPaths(paths) array
        +scanQueryMiddlewares(paths) array
        +scanFieldMiddlewares(paths) array
    }

    class RootFieldConverter {
        +buildQueryType(resolvers) ObjectType
        +buildMutationType(resolvers) ObjectType
        -collectRootFields(resolvers, annotation) array
        -buildPaginateType(paginate) Type
        -mergePaginateArgs(args, paginate) array
        -buildResolver(class, method) callable
        -buildArgs(method) array
    }

    class TypeResolver {
        +register(className, asInput) void
        +resolve(className) TypeKind
        +isScalar(name) bool
    }

    class TypeRegistry {
        +set(name, factory) void
        +get(name) Type
        +getClassName(shortName) string
        +mapClassName(className, typeName) void
    }

    class PhpTypeMapper {
        +mapReturnType(type, annotation) Type
        +mapParameterType(type, annotation) Type
        +resolve(typeString) Type
    }

    class Executor {
        -Schema $schema
        -MiddlewarePipeline $pipeline
        +execute(query, root, context, vars) ExecutionResult
    }

    class MiddlewarePipeline {
        +add(middleware) self
        +execute(context) mixed
    }

    class FieldMiddlewarePipeline {
        +add(middleware) self
        +execute(context, resolver) mixed
    }

    class ExecutionContext {
        +string $query
        +array $variables
        +getAnnotation(class) Annotation
        +setAnnotation(class, annotation) void
    }

    class FieldExecutionContext {
        +string $parentTypeName
        +FieldDefinition $field
        +array $args
        +mixed $context
        +getAnnotation(class) Annotation
        +buildCacheKey(prefix) string
    }

    GraphQLEngine --> EngineConfig : config
    GraphQLEngine --> Driver : driver
    GraphQLEngine --> Executor : executor
    GraphQLEngine --> MiddlewarePipeline : query pipeline
    GraphQLEngine --> FieldMiddlewarePipeline : field pipeline
    GraphQLEngine --> ClassScanner : scanner

    Driver --> RootFieldConverter
    Driver --> TypeResolver
    Driver --> TypeRegistry
    Driver --> PhpTypeMapper
    Driver --> ClassScanner

    RootFieldConverter --> PhpTypeMapper
    RootFieldConverter --> TypeResolver
    RootFieldConverter --> TypeRegistry
    RootFieldConverter --> FieldMiddlewarePipeline

    TypeResolver --> TypeRegistry
    TypeResolver --> TypeConverterFactory

    Executor --> MiddlewarePipeline
    Executor --> ExecutionContext
```

---

## 五、UML 类图：中间件体系

```mermaid
classDiagram
    class MiddlewareInterface {
        <<interface>>
        +handle(context, next) mixed
        +getName() string
    }

    class FieldMiddlewareInterface {
        <<interface>>
        +handleField(context, next) mixed
    }

    class LoggingMiddleware {
        +handle(ctx, next) mixed
    }
    class RateLimitMiddleware {
        +handle(ctx, next) mixed
    }
    class ValidationMiddleware {
        +handle(ctx, next) mixed
    }
    class CacheMiddleware {
        +handle(ctx, next) mixed
    }

    class FieldSecurityMiddleware {
        -?GuardInterface guard
        +handleField(ctx, next) mixed
    }
    class FieldValidationMiddleware {
        -ValidatorInterface validator
        +handleField(ctx, next) mixed
    }
    class FieldCacheMiddleware {
        -CacheInterface cache
        +handleField(ctx, next) mixed
    }

    class GuardInterface {
        <<interface>>
        +check(abilities) bool
    }

    MiddlewareInterface <|.. LoggingMiddleware
    MiddlewareInterface <|.. RateLimitMiddleware
    MiddlewareInterface <|.. ValidationMiddleware
    MiddlewareInterface <|.. CacheMiddleware

    FieldMiddlewareInterface <|.. FieldSecurityMiddleware
    FieldMiddlewareInterface <|.. FieldValidationMiddleware
    FieldMiddlewareInterface <|.. FieldCacheMiddleware

    FieldSecurityMiddleware --> GuardInterface
```

---

## 六、UML 类图：分页体系

```mermaid
classDiagram
    class Paginate {
        +string nodeType
        +string style
        +int defaultPerPage
    }

    class PaginationType {
        +type(nodeName, nodeType) ObjectType
        +build(items, total, perPage, page) array
    }

    class SimplePaginationType {
        +type(nodeName, nodeType) ObjectType
        +build(items, perPage, page, hasMore) array
    }

    class ConnectionBuilder {
        +type(nodeName, nodeType) ObjectType
        +build(nodes, total, limit, offset) array
    }

    class PaginationHelper {
        +paginate(query, page, perPage) array
        +simplePaginate(query, page, perPage) array
        +cursorPaginate(query, first, after) array
    }

    class PageInfo {
        +type() ObjectType
    }

    Paginate --> PaginationType : offset
    Paginate --> SimplePaginationType : simple
    Paginate --> ConnectionBuilder : cursor
    ConnectionBuilder --> PageInfo
    PaginationHelper --> PaginationType
    PaginationHelper --> SimplePaginationType
    PaginationHelper --> ConnectionBuilder
```

---

## 七、UML 类图：注解体系

```mermaid
classDiagram
    class Annotation {
        <<base>>
    }

    class Query {
        +string name
        +string description
        +?string type
    }
    class Mutation {
        +string name
        +string description
        +?string type
    }
    class Guard {
        +array abilities
    }
    class Paginate {
        +string nodeType
        +string style
        +int defaultPerPage
    }
    class Arg {
        +string name
        +?string type
        +?string description
    }
    class Field {
        +?string name
        +?string type
        +bool hidden
    }
    class Type {
        +string name
        +string description
    }
    class QueryMiddleware {
        +int priority
    }
    class FieldMiddleware {
        +int priority
    }
    class Cache {
        +?string key
        +int ttl
    }
    class Validation {
        +?string field
        +?string rules
    }
    class Privacy {
        +policy
    }
    class Rules {
        +?string rules
    }

    Annotation <|-- Query
    Annotation <|-- Mutation
    Annotation <|-- Guard
    Annotation <|-- Paginate
    Annotation <|-- Arg
    Annotation <|-- Field
    Annotation <|-- Type
    Annotation <|-- QueryMiddleware
    Annotation <|-- FieldMiddleware
    Annotation <|-- Cache
    Annotation <|-- Validation
    Annotation <|-- Privacy
    Annotation <|-- Rules
```

---

## 八、UML 类图：错误体系

```mermaid
classDiagram
    class GraphQLError {
        +string code
        +static validation(msg, errors) GraphQLError
        +static unauthorized() GraphQLError
        +static rateLimited() GraphQLError
    }

    class ClientSafeError {
        +string category
    }

    class AuthorizationError {
        +category = 'authorization'
    }

    class ValidationError {
        +array errors
        +category = 'validation'
    }

    class ErrorHandler {
        +handle(throwable) Error
    }

    GraphQLError --|> "extends" Error : GraphQL\Error\Error
    ClientSafeError --|> "extends" Error : GraphQL\Error\Error
    AuthorizationError --|> ClientSafeError
    ValidationError --|> ClientSafeError
```

---

## 九、认证流程

```
请求进入 → GraphQLController::index()
  ├─ 提取 Authorization: Bearer <token>
  ├─ AuthManager::guard()->decodeToken(token) → userId
  ├─ AuthContextInterface::setUserId(userId)
  └─ GraphQLEngine::execute(query, variables, context)

字段解析时：
  ├─ 无 #[Guard] → 公开，直接 invoke
  ├─ #[Guard] 无参数 → FieldSecurityMiddleware → guard->check([])
  │    └─ check([]) → 只检查 AuthContext::getUserId() 非空
  └─ #[Guard(['commerce:view'])] → FieldSecurityMiddleware → guard->check(['commerce:view'])
       └─ check(['commerce:view']) → 检查登录 + RBAC 权限
```

---

## 十、分页流程

```
#[Paginate(nodeType: 'User')] 标注在 Query 方法上

Schema 构建时：
  ├─ field.type = fn() => PaginationType::type('User', userType)  // 延迟解析
  └─ args += page/perPage (若方法签名未声明)

字段解析时：
  ├─ Resolver 返回 LengthAwarePaginatorInterface
  ├─ buildResolver 检测到 Paginator
  ├─ 从 TypeRegistry 获取 'User' → MslBit\GraphQL\Dto\Entity\User
  ├─ array_map: Model → new User(model.toArray())
  └─ PaginationType::build(items, total, perPage, currentPage)
       → {items, total, per_page, current_page, from, to, last_page, has_more_pages}
```